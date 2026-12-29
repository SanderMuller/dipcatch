<?php declare(strict_types=1);

namespace App\Livewire;

use App\Billing\PlanLimits;
use App\Models\Product;
use App\Models\User;
use App\Support\DashboardDigest;
use App\Support\HeadlinePrice;
use App\Support\PriceVerdicts;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Component;

/**
 * What the account is watching, and what dropped.
 *
 * Every figure is scoped to the signed-in user; the Filament widgets did the
 * same and nothing else enforces it.
 */
final class Dashboard extends Component
{
    public function render(): View
    {
        $activeDrops = $this->activeDrops();
        $atAlert = $this->atAlert();
        // Excluded in the query, not after it, so six cards still fill.
        $dropCards = $this->activeDrops(limit: 6, except: $atAlert->modelKeys());
        $cards = [...$atAlert, ...$dropCards];
        $headlines = HeadlinePrice::forProducts($cards);
        $watching = $this->watching();
        $digest = DashboardDigest::forUser($this->user());

        return view('livewire.dashboard', [
            'activeDropCount' => $activeDrops->count(),
            'activeDrops' => $activeDrops,
            'atAlert' => $atAlert,
            'dropCards' => $dropCards,
            'headlines' => $headlines,
            'verdicts' => PriceVerdicts::forProducts($cards, $headlines),
            'watching' => $watching,
            'needsSecondShop' => $this->needsSecondShop($watching),
            'canAddProduct' => app(PlanLimits::class)->canAddProduct($this->user()),
            'hasAnyProduct' => $watching->isNotEmpty(),
            'digest' => $digest,
            'storeTrips' => array_values(array_filter($digest->trips, fn (array $trip): bool => $trip['hasStore'])),
            'onlineTrips' => array_values(array_filter($digest->trips, fn (array $trip): bool => ! $trip['hasStore'])),
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * Products currently below the threshold that alerted on them.
     *
     * @param  array<int, int|string>  $except
     * @return EloquentCollection<int, Product>
     */
    private function activeDrops(int $limit = 10, array $except = []): EloquentCollection
    {
        return Product::query()
            ->where('user_id', $this->user()->id)
            ->whereKeyNot($except)
            // As "Only discounts" on the product list: a drop the card shows a
            // badge for, not a price that has climbed back to its reference.
            ->inVisibleDrop()
            // One query each for the whole list rather than one per row.
            ->with(['cheapestShop', 'shops', 'latestPriceDropEvent'])
            // Biggest first: the drop worth acting on leads, not the newest.
            ->orderByDesc(Product::liveDropPercentQuery())
            ->latest('last_notified_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Active products at or under the alert price their owner set.
     *
     * @return EloquentCollection<int, Product>
     */
    private function atAlert(): EloquentCollection
    {
        return Product::query()
            ->where('user_id', $this->user()->id)
            ->atTarget()
            ->with(['cheapestShop', 'shops', 'latestPriceDropEvent'])
            // PostgreSQL sorts NULL first when descending: a product that never alerted goes last.
            ->orderByRaw('last_notified_at is null')
            ->latest('last_notified_at')
            ->latest('updated_at')
            ->limit(6)
            ->get();
    }

    /**
     * The most recently tracked products, drops or not. Carries no `active`
     * filter, so an empty result also answers "has this account any product
     * at all" without a second query.
     *
     * @return EloquentCollection<int, Product>
     */
    private function watching(): EloquentCollection
    {
        return Product::query()
            ->where('user_id', $this->user()->id)
            ->withCount('shops')
            ->latest('created_at')
            ->limit(5)
            ->get();
    }

    /**
     * DipCatch only pays off once a product is tracked at more than one shop,
     * so an account that has never done it gets one nudge. It disappears by
     * itself.
     *
     * @param  EloquentCollection<int, Product>  $watching
     */
    private function needsSecondShop(EloquentCollection $watching): bool
    {
        if ($watching->isEmpty()) {
            return false;
        }

        return ! Product::query()
            ->where('user_id', $this->user()->id)
            ->has('shops', '>=', 2)
            ->exists();
    }
}
