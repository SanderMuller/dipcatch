<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Products\CategoriseProduct;
use App\Actions\Products\SaveAlert;
use App\Actions\Products\UpdateProductDetails;
use App\Actions\Tracking\ConfirmNewProduct;
use App\Billing\PlanLimitReached;
use App\Billing\PlanLimits;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ConfirmProductRequest;
use App\Http\Requests\App\CreateProductPageRequest;
use App\Http\Requests\App\ManualProductRequest;
use App\Http\Requests\App\ProductDetailsRequest;
use App\Http\Requests\App\SaveProductAlertRequest;
use App\Http\Web\Toast;
use App\Http\Web\WizardPresenter;
use App\Models\Product;
use App\Models\WebDiscovery;
use App\Services\ShopDiscovery\WebShopDiscovery;
use App\Support\Drafts\DraftFailure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Adding a product, in three steps: the product (from a shop link, a name
 * search, or by hand), more shops, then the alert.
 *
 * Leaving step 1 saves the product: the shop suggestions and the add-shop
 * form both need one. A product left behind after that is tracked like any
 * other, on the default alert.
 */
final class CreateProductController extends Controller
{
    use ReadsOwnAccount;

    public function __construct(private readonly PlanLimits $limits) {}

    public function create(CreateProductPageRequest $request, WizardPresenter $present): Response
    {
        $user = $this->user($request);
        $productId = $request->productId();
        // Steps 2 and 3 need a product.
        $step = $productId === '' ? 1 : $request->step();

        return Inertia::render('products/create', [
            'title' => __('Track a product'),
            'mode' => $request->mode(),
            'step' => $step,
            ...($productId === ''
                ? ['product' => null, ...$present->start($user, $request->idea())]
                : $present->step($step, $this->ownProduct($request, $productId), $user)),
        ]);
    }

    /** The product a shop's page describes, with that shop. */
    public function store(ConfirmProductRequest $request, ConfirmNewProduct $confirm): RedirectResponse
    {
        $user = $this->user($request);
        $input = $request->safe();

        try {
            // Before the draft is opened: opening spends it, and the person
            // may make room and press the button again. The write checks once more.
            $this->limits->guardProduct($user);
            $product = $confirm($user, $input->string('draft')->toString(), $input->string('title')->trim()->toString(), imageUrl: $input->nullableString('image_url'));
        } catch (PlanLimitReached $e) {
            return back()->withErrors(['limit' => $e->getMessage()]);
        }

        return $product instanceof DraftFailure
            ? back()->withErrors(['draft' => __('This page needs another check before it can be added.')])
            : self::toStep(2, $product);
    }

    /** A product filled in by hand, without a shop. */
    public function storeManual(ManualProductRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $input = $request->safe();

        try {
            // The guard runs inside the transaction that writes the row, so
            // two tabs at the limit cannot both get through.
            $product = DB::transaction(function () use ($user, $input): Product {
                $this->limits->guardProduct($user);

                return Product::query()->create([
                    'user_id' => $user->id,
                    'title' => $input->string('title')->trim()->toString(),
                    'image_url' => $input->nullableString('image_url'),
                    'currency' => $input->string('currency')->toString(),
                    'active' => true,
                ]);
            });
        } catch (PlanLimitReached $e) {
            return back()->withErrors(['limit' => $e->getMessage()]);
        }

        CategoriseProduct::afterResponseFor($product);

        return self::toStep(2, $product);
    }

    /** Leaving step 1 by any route saves the name and photo, as Next does. */
    public function updateDetails(ProductDetailsRequest $request, string $product, UpdateProductDetails $update): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $input = $request->safe();

        $update($product, $input->string('title')->toString(), $input->nullableString('image_url'));

        return self::toStep($input->integer('step'), $product);
    }

    /**
     * Starts web discovery for a product that has none yet, such as one saved
     * by hand: nothing else would until the nightly run.
     */
    public function startDiscovery(Request $request, string $product, WebShopDiscovery $discovery): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);

        if (! WebDiscovery::query()->whereKey($product->id)->exists()) {
            $discovery->queue($product);
        }

        return back();
    }

    /** The last step: the alert, and then the product itself. */
    public function finish(SaveProductAlertRequest $request, string $product, SaveAlert $save): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $alert = $request->alert($this->user($request), $product);

        $save($product, $alert->valuesFor($product), $alert->suggestedTarget);

        Toast::success(__('Now tracking :title.', ['title' => $product->title]), __('Product created'));

        return redirect()->route('app.products.show', $product);
    }

    private static function toStep(int $step, Product $product): RedirectResponse
    {
        return redirect()->route('app.products.create', ['product' => $product->id, 'step' => $step]);
    }
}
