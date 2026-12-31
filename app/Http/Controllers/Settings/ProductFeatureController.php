<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\SwitchOnAiFeature;
use App\Enums\AiFeature;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\RendersSettings;
use App\Http\Requests\Settings\UpdateProductFeaturesRequest;
use App\Http\Web\Toast;
use App\Models\HiddenShop;
use App\Models\User;
use App\Support\Favicon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * The AI features a person switches on themselves. Both choices are stored on
 * any plan; entitlements decide whether they do anything, so a choice made on
 * a trial survives the downgrade.
 */
final class ProductFeatureController extends Controller
{
    use ReadsOwnAccount;
    use RendersSettings;

    public function edit(Request $request): Response
    {
        $user = $this->user($request);

        return $this->settingsPage('product-features', __('Product features'), [
            'features' => array_map(static fn (AiFeature $feature): array => [
                'column' => $feature->column(),
                'label' => $feature->label(),
                'does' => $feature->does(),
                'allowed' => $feature->planAllows($user),
                'on' => $feature->isOn($user),
            ], [AiFeature::ShopChecks, AiFeature::Categories]),
            'hiddenShops' => fn (): array => $this->hiddenShops($user),
        ]);
    }

    public function update(UpdateProductFeaturesRequest $request, SwitchOnAiFeature $switchOn): RedirectResponse
    {
        $user = $this->user($request);
        $categories = $request->safe()->boolean('auto_categories');
        $shopChecks = $request->safe()->boolean('shop_checks');
        $switchedOnCategories = $categories && ! $user->auto_categories;
        $switchedOnShopChecks = $shopChecks && ! $user->shop_checks;

        $user->forceFill(['auto_categories' => $categories, 'shop_checks' => $shopChecks])->save();

        $queued = $switchedOnCategories ? $switchOn->startWork($user, AiFeature::Categories) : 0;

        if ($switchedOnShopChecks) {
            $switchOn->startWork($user, AiFeature::ShopChecks);
        }

        Toast::success($queued > 0
            ? __('Saved. DipCatch is sorting your products without a category now.')
            : __('Saved.'));

        return back();
    }

    /**
     * The shops the person chose never to have suggested.
     *
     * @return list<array{host: string, label: string, favicon: string}>
     */
    private function hiddenShops(User $user): array
    {
        // Sorted here: whether the database puts SPAR before koffie.test depends on its collation.
        return array_values($user->hiddenShops()->get()->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->map(static fn (HiddenShop $shop): array => [
            'host' => $shop->host,
            'label' => $shop->label,
            'favicon' => Favicon::url($shop->host),
        ])->all());
    }
}
