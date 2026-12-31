<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Billing\PlanLimits;
use App\Enums\AiPromptPlace;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ProductPageRequest;
use App\Http\Web\AiPromptPresenter;
use App\Http\Web\Data\AiPrompt;
use App\Http\Web\PriceHistoryPresenter;
use App\Http\Web\ProductPagePresenter;
use App\Http\Web\ProductShopsPresenter;
use App\Http\Web\ShopSuggestionsPresenter;
use App\Support\HeadlinePrice;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One product: its price, the shops it is tracked at, and the history chart.
 * An action or a change of range asks only for the props that follow from it,
 * so each of those is a closure.
 */
final class ProductPageController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(ProductPageRequest $request, string $product, PlanLimits $limits): Response
    {
        $user = $this->user($request);
        $product = $this->ownProduct($request, $product);
        $headline = HeadlinePrice::of($product);
        $range = $request->range();

        return Inertia::render('products/show', [
            'title' => $product->title,
            'product' => static fn (): array => ProductPagePresenter::product($product, $headline),
            'sharing' => static fn (): array => ProductPagePresenter::sharing($product, $user),
            'alerts' => static fn (): array => ProductPagePresenter::alerts($product, $user),
            'shops' => static fn (): array => ProductShopsPresenter::of($product, $headline, $user),
            'history' => static fn (): array => PriceHistoryPresenter::of($product, $user, $range),
            'addShop' => $request->addShop(),
            // No suggestions at the shop limit: each would end at the same
            // refusal, after a live fetch of the page.
            'shopSuggestions' => Inertia::defer(static fn (): ?array => $limits->canAddShop($product) ? ShopSuggestionsPresenter::of($product, $user) : null),
            // After the suggestions: both can offer the same AI feature, and the first to ask gets it.
            'packSizePrompt' => Inertia::defer(static fn (): ?AiPrompt => AiPromptPresenter::at(AiPromptPlace::PackSize, $user)),
        ]);
    }
}
