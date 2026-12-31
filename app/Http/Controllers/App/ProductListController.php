<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Billing\BillingGate;
use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimits;
use App\Billing\ProPrice;
use App\Enums\AiPromptPlace;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ProductListRequest;
use App\Http\Web\AiPromptPresenter;
use App\Http\Web\Data\AiPrompt;
use App\Http\Web\ProductListPresenter;
use App\Http\Web\ShopPresenter;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\ProductList\ProductListFilter;
use App\Support\ProductList\ProductListQuery;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The product list. It changes nothing: pausing and resuming live on the
 * product page. A change of filter asks only for the props that follow from
 * it, so each of those is a closure.
 */
final class ProductListController extends Controller
{
    use ReadsOwnAccount;

    /** The hint shows from this many products left, so the limit is never a surprise. */
    private const int PRODUCT_LIMIT_HINT_FROM = 3;

    public function __invoke(ProductListRequest $request, PlanLimits $limits): Response
    {
        $user = $this->user($request);
        $filter = $request->filter();
        $list = new ProductListQuery($user, $filter);

        if ($request->picksSort()) {
            Cookie::queue(ProductListRequest::SORT_COOKIE, $filter->sort, 60 * 24 * 365);
        }

        return Inertia::render('products/index', [
            'title' => __('Products'),
            'filters' => $filter,
            'products' => static fn (): array => ProductListPresenter::products($list),
            'categoryGroups' => static fn (): array => ProductListPresenter::categoryGroups($list),
            'shops' => static fn (): array => array_map(ShopPresenter::name(...), $list->shopHosts()),
            'searchSuggestions' => static fn (): array => ProductListPresenter::searchSuggestions($list),
            'offersNoCategory' => $list->offersNoCategory(...),
            'offersOnList' => $list->offersOnList(...),
            'autoCategoriesPromo' => fn (): ?array => $this->autoCategoriesPromo($user, $filter),
            'canAddProduct' => static fn (): bool => $limits->canAddProduct($user),
            'productLimitHint' => fn (): ?string => $this->productLimitHint($user),
            'aiPrompt' => static fn (): ?AiPrompt => AiPromptPresenter::at(AiPromptPlace::ProductList, $user),
        ]);
    }

    /**
     * Beside the products without a category, for an account that Pro would
     * sort them for: the feature is switched on here, this account can buy
     * Pro (the billing page's own rule), and does not have it yet.
     *
     * @return array{offersTrial: bool}|null
     */
    private function autoCategoriesPromo(User $user, ProductListFilter $filter): ?array
    {
        $canBuy = $filter->category === ProductListFilter::NO_CATEGORY
            && TypeSafeClient::configured()
            && BillingGate::isOpen()
            && $user->billing_blocked_at === null
            && ! $user->hasLivePlaySubscription()
            && ! $user->entitlements()->allowsAutoCategories();

        // "Try" only when checkout starts a free trial for this account.
        return $canBuy ? ['offersTrial' => ProPrice::trialDays() > 0 && $user->qualifiesForTrial()] : null;
    }

    /**
     * A free account close to its product limit, said before the add button
     * goes grey rather than only in its tooltip.
     */
    private function productLimitHint(User $user): ?string
    {
        $limit = $user->isPro() ? null : $user->entitlements()->maxProducts();

        if ($limit === null) {
            return null;
        }

        $count = $user->products()->count();

        if ($limit - $count > self::PRODUCT_LIMIT_HINT_FROM) {
            return null;
        }

        $proLimit = Entitlements::of(Plan::Pro)->maxProducts();

        // An account back on Free can follow more than the plan allows; it
        // keeps them all, so the hint says so rather than claim the limit.
        return match (true) {
            $count > $limit => __('You follow :count products. Your plan allows :limit, so you cannot add more. Pro follows up to :pro.', ['count' => $count, 'limit' => $limit, 'pro' => $proLimit]),
            $count === $limit => __('You follow all :limit products your plan allows. Pro follows up to :pro.', ['limit' => $limit, 'pro' => $proLimit]),
            default => __('You follow :count of the :limit products your plan allows. Pro follows up to :pro.', ['count' => $count, 'limit' => $limit, 'pro' => $proLimit]),
        };
    }
}
