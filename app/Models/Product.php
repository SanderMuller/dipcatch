<?php declare(strict_types=1);

namespace App\Models;

use App\Actions\Drops\DetectDrop;
use App\Actions\Drops\DetectUnitPriceTarget;
use App\Enums\CategorySource;
use App\Enums\PriceDisplay;
use App\Enums\ProductCategory;
use App\Enums\ShopHealth;
use App\Enums\TrackingIdea;
use App\Services\Drops\Reference;
use App\Support\ComparablePacks;
use App\Support\ImageUrl;
use App\Support\Numeric;
use App\Support\PackSize;
use App\Support\TargetBasis;
use App\Support\UnitTargetConversion;
use App\Support\UnitTargetMath;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * @property ProductCategory|null $category
 * @property CategorySource|null $category_set_by
 * @property ProductCategory|null $suggested_category
 * @property TrackingIdea|null $tracking_idea
 * @property PriceDisplay|null $price_display
 * @property CarbonImmutable|null $history_kept_from
 * @property CarbonImmutable|null $listed_at
 * @property CarbonImmutable|null $list_checked_at
 * @property string|null $unit_price_target The per-unit target as the owner set it, in {@see $unit_price_target_unit}.
 * @property string|null $unit_price_target_unit `g`, `ml`, `piece`, or `pack` for a price for one shop's pack ({@see UnitTargetConversion::PACK}); null for a target set before units were recorded.
 * @property string|null $unit_price_target_shop_id The shop a `pack` target compares with; null for any other target.
 * @property string|null $unit_price_target_effective The target in today's comparison unit; null while it cannot be expressed in it.
 * @property string|null $unit_price_notified_unit The unit `unit_price_notified` is money in.
 * @property-read PriceDropEvent|null $latestPriceDropEvent
 * @property string|null $gtin_warning_hidden_for The article numbers the owner hid the mismatch warning for, sorted and comma-joined.
 */
#[Unguarded]
final class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUuids;

    private const int BC_SCALE = 4;

    /**
     * Always false, as `HasUuids` answers too, but without building an array:
     * Eloquent asks this on every attribute read, tens of thousands of times
     * on a page with many products.
     */
    public function getIncrementing(): bool
    {
        return false;
    }

    protected static function booted(): void
    {
        // `updating` only, not `saving`: it never fires on insert, so a
        // fresh row's own target and latch (set together, e.g. by a
        // factory) survive untouched.
        self::updating(function (self $product): void {
            // A target given a unit for the first time keeps its latch: that
            // only records what the number already meant. Moving it from one
            // unit to another is a new target, even at the same number, and
            // so is a pack target moved to another shop.
            if ($product->isDirty('unit_price_target')
                || ($product->isDirty('unit_price_target_unit') && $product->getOriginal('unit_price_target_unit') !== null)
                || $product->isDirty('unit_price_target_shop_id')) {
                $product->unit_price_notified = null;
                $product->unit_price_notified_unit = null;
                $product->unit_price_notified_at = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cheapest_price' => 'decimal:2',
            'best_value_price' => 'decimal:2',
            'best_value_pack_quantity' => 'decimal:2',
            // Four, unlike the pack-money columns above: a price per piece is
            // often under a cent's worth of resolution. See PackSize.
            'unit_price_target' => 'decimal:4',
            'unit_price_target_effective' => 'decimal:4',
            'unit_price_notified' => 'decimal:4',
            'unit_price_notified_at' => 'datetime',
            'last_notified_price' => 'decimal:2',
            'last_notified_at' => 'datetime',
            'history_kept_from' => 'datetime',
            'listed_at' => 'datetime',
            'list_checked_at' => 'datetime',
            'active' => 'boolean',
            'category' => ProductCategory::class,
            'category_set_by' => CategorySource::class,
            'suggested_category' => ProductCategory::class,
            'tracking_idea' => TrackingIdea::class,
            'price_display' => PriceDisplay::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Shop, $this>
     */
    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }

    /**
     * @return BelongsTo<Shop, $this>
     */
    public function cheapestShop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'cheapest_shop_id');
    }

    /**
     * The shop with the lowest price per unit — the better deal, and the basis a
     * drop is decided on. Kept apart from {@see cheapestShop()}, which stays the
     * smallest amount of money handed over.
     *
     * @return BelongsTo<Shop, $this>
     */
    public function bestValueShopRelation(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'best_value_shop_id');
    }

    /**
     * @return HasMany<ProductCheapestHistory, $this>
     */
    public function cheapestHistory(): HasMany
    {
        return $this->hasMany(ProductCheapestHistory::class);
    }

    /**
     * @return HasMany<PriceDropEvent, $this>
     */
    public function priceDropEvents(): HasMany
    {
        return $this->hasMany(PriceDropEvent::class);
    }

    /**
     * @return HasMany<ShopSuggestionDismissal, $this>
     */
    public function suggestionDismissals(): HasMany
    {
        return $this->hasMany(ShopSuggestionDismissal::class);
    }

    /**
     * @return HasMany<ShopSuggestionVerdict, $this>
     */
    public function suggestionVerdicts(): HasMany
    {
        return $this->hasMany(ShopSuggestionVerdict::class);
    }

    /**
     * @return HasOne<PriceDropEvent, $this>
     */
    public function latestPriceDropEvent(): HasOne
    {
        // Not ofMany(): that aggregates MAX over the uuid key, which Postgres refuses.
        return $this->hasOne(PriceDropEvent::class)->latest('fired_at')->latest('id');
    }

    /**
     * The drop a product is in now, in SQL: its latest alert while the latch
     * is set, measured the way the card's badge is
     * ({@see activeDropPercent()}). Today's price against the alert's
     * reference, in the basis the alert fired on, and nothing once the price is
     * back; the alert's own figure only when no price is known. Nothing for an
     * alert on pack prices once the product compares per unit.
     *
     * @return EloquentQueryBuilder<PriceDropEvent>
     */
    public static function liveDropPercentQuery(): EloquentQueryBuilder
    {
        return PriceDropEvent::query()
            // Real division throughout (`* 1.0`, `100.0`): SQLite stores a
            // whole decimal as an integer and would divide integers. The unit
            // price is rounded to four decimals, as dropBasisPrice() stores it.
            ->selectRaw(<<<'SQL'
                CASE
                    WHEN comparison_unit IS NULL AND products.best_value_pack_unit IS NOT NULL
                        THEN NULL
                    WHEN comparison_unit IS NULL AND reference_price > 0 AND products.cheapest_price IS NOT NULL
                        THEN CASE WHEN products.cheapest_price < reference_price
                            THEN (reference_price - products.cheapest_price) * 100.0 / reference_price END
                    WHEN comparison_unit IS NOT NULL AND reference_unit_price > 0
                        AND products.best_value_price > 0 AND products.best_value_pack_quantity > 0
                        AND products.best_value_pack_unit = comparison_unit
                        THEN CASE WHEN ROUND(products.best_value_price * 1.0 / products.best_value_pack_quantity
                                * (CASE comparison_unit WHEN 'piece' THEN 1 ELSE 1000 END), 4) < reference_unit_price
                            THEN (reference_unit_price - ROUND(products.best_value_price * 1.0 / products.best_value_pack_quantity
                                * (CASE comparison_unit WHEN 'piece' THEN 1 ELSE 1000 END), 4)) * 100.0 / reference_unit_price END
                    ELSE drop_pct
                END
                SQL)
            ->whereColumn('price_drop_events.product_id', 'products.id')
            ->whereNotNull('products.last_notified_price')
            ->latest('fired_at')
            ->latest('id')
            ->limit(1);
    }

    /**
     * @param  EloquentQueryBuilder<$this>  $query
     */
    #[Scope]
    protected function onShoppingList(EloquentQueryBuilder $query): void
    {
        $query->whereNotNull('listed_at');
    }

    public function isOnShoppingList(): bool
    {
        return $this->listed_at !== null;
    }

    public function isCrossedOff(): bool
    {
        return $this->listed_at !== null && $this->list_checked_at !== null;
    }

    /**
     * Puts the product on the list, un-crossed. A list change must not touch
     * `updated_at`: the dashboard orders its trips by it.
     */
    public function addToShoppingList(): void
    {
        $this->writeListColumns(fn (EloquentQueryBuilder $query): int => $query->update(['listed_at' => now(), 'list_checked_at' => null]));
    }

    /**
     * Only while the product is still listed: another tab may have removed
     * it, and crossing it off must not bring it back.
     */
    public function setCrossedOff(bool $crossedOff): void
    {
        $this->writeListColumns(fn (EloquentQueryBuilder $query): int => $query->onShoppingList()->update(['list_checked_at' => $crossedOff ? now() : null]));
    }

    public function removeFromShoppingList(): void
    {
        $this->writeListColumns(fn (EloquentQueryBuilder $query): int => $query->update(['listed_at' => null, 'list_checked_at' => null]));
    }

    /**
     * Takes every crossed-off product of the account off its list.
     */
    public static function clearCrossedOffFor(User $user): int
    {
        return self::withoutTimestamps(fn (): int => self::query()
            ->where('user_id', $user->id)
            ->onShoppingList()
            ->whereNotNull('list_checked_at')
            ->update(['listed_at' => null, 'list_checked_at' => null]));
    }

    /**
     * @param  Closure(EloquentQueryBuilder<self>): int  $write
     */
    private function writeListColumns(Closure $write): void
    {
        self::withoutTimestamps(fn (): int => $write(self::query()->whereKey($this->getKey())));

        $this->refresh();
    }

    /**
     * An active product at or under the alert price its owner set, compared
     * as {@see isAtTarget()} does, on the stored best value. A `pack` target
     * reads its pinned shop, on the conditions of {@see eligibleShops()}.
     * Product columns are unqualified or `products.`, so it also reads a
     * subquery aliased `products`.
     */
    public const string AT_TARGET_SQL = <<<'SQL'
        active = TRUE AND (
            ((unit_price_target_unit IS NULL OR unit_price_target_unit <> 'pack')
                AND (CASE WHEN unit_price_target_unit IS NULL THEN unit_price_target ELSE unit_price_target_effective END) IS NOT NULL
                AND best_value_price > 0 AND best_value_pack_quantity > 0
                AND ROUND(best_value_price * 1.0 / best_value_pack_quantity
                    * (CASE best_value_pack_unit WHEN 'piece' THEN 1 ELSE 1000 END), 6)
                    <= (CASE WHEN unit_price_target_unit IS NULL THEN unit_price_target ELSE unit_price_target_effective END))
            OR (unit_price_target_unit = 'pack' AND unit_price_target IS NOT NULL AND EXISTS (
                SELECT 1 FROM shops AS pinned_shops
                WHERE pinned_shops.id = products.unit_price_target_shop_id
                    AND pinned_shops.product_id = products.id
                    AND pinned_shops.active = TRUE
                    AND pinned_shops.health <> 'dead'
                    AND pinned_shops.kind <> 'reference'
                    AND pinned_shops.consumer_price_issue IS NULL
                    AND pinned_shops.currency = products.currency
                    AND (pinned_shops.current_in_stock IS NULL OR pinned_shops.current_in_stock = TRUE)
                    AND pinned_shops.current_price IS NOT NULL
                    AND pinned_shops.current_price <= products.unit_price_target))
        )
        SQL;

    /**
     * @param EloquentQueryBuilder<$this> $query
     */
    #[Scope]
    protected function atTarget(EloquentQueryBuilder $query): void
    {
        $query->whereRaw(self::AT_TARGET_SQL);
    }

    /**
     * Products whose card shows a drop badge: a drop measured live, from half
     * a percent, as the badge rounds it. The latch alone also holds a price
     * that has climbed back to where it was.
     *
     * @param EloquentQueryBuilder<$this> $query
     */
    #[Scope]
    protected function inVisibleDrop(EloquentQueryBuilder $query): void
    {
        // A literal, not a binding: SQLite (the local database) receives a
        // bound float as text, and there no number compares >= a text value.
        $query->where(self::liveDropPercentQuery(), '>=', DB::raw('0.5'));
    }

    /**
     * The drop the product is still in: the alert that last fired, while the
     * price has not recovered. `last_notified_price` is the latch DetectDrop
     * clears on recovery, so the latest event is the current drop only while
     * the latch is set.
     */
    public function activeDrop(): ?PriceDropEvent
    {
        if ($this->last_notified_price === null) {
            return null;
        }

        return $this->latestPriceDropEvent;
    }

    /**
     * How far the current cheapest price sits below the reference the alert
     * fired from, in whole percent. The latch holds until the price is back
     * at the reference, so the price can have climbed since the alert; the
     * event's own percentage is only the fallback when no price is known.
     */
    public function activeDropPercent(): ?int
    {
        $drop = $this->activeDrop();

        if ($drop === null) {
            return null;
        }

        // Both sides in the basis the alert fired on. Mixing an event's unit
        // reference with today's pack price answers a question nobody asked and
        // gets the badge wrong by whatever the pack size is.
        $unit = is_string($drop->comparison_unit) ? $drop->comparison_unit : null;

        // An alert on pack prices, on a product that now compares per unit: it
        // compared packs that can differ in size — a 240 g box against an
        // 840 g one read as 61% off — so it is not a drop anyone can trust.
        if ($unit === null && $this->best_value_pack_unit !== null) {
            return null;
        }
        $referenceValue = $unit === null ? $drop->reference_price : $drop->reference_unit_price;
        $current = $this->dropBasisPrice($unit);

        if ($referenceValue === null) {
            return (int) round((float) $drop->drop_pct);
        }

        $reference = Numeric::str((string) $referenceValue);

        if ($current === null || bccomp($reference, '0', self::BC_SCALE) <= 0) {
            return (int) round((float) $drop->drop_pct);
        }

        $fraction = bcdiv(bcsub($reference, Numeric::str($current), self::BC_SCALE), $reference, self::BC_SCALE);

        return max(0, (int) round((float) $fraction * 100));
    }

    /**
     * Whether the owner set a target that is checked. Such a product alerts on
     * its target and nothing else: no default drop. A target only counts when
     * it can fire now ({@see TargetBasis()}), as `DetectUnitPriceTarget`
     * checks. Otherwise the product would be left with no working alert.
     */
    public function hasActiveTarget(): bool
    {
        return $this->targetBasis() !== null;
    }

    /**
     * Whether the price is at or under the target the owner set, right now:
     * the best value per unit, or the pinned shop's price for a `pack`
     * target. The same comparison the target alert makes.
     */
    public function isAtTarget(): bool
    {
        $basis = $this->targetBasis();

        return $basis !== null && DetectUnitPriceTarget::meets($basis->value, $basis->target);
    }

    /**
     * What the target compares with now: the best value's price per unit, or
     * the pinned shop's price for a `pack` target. Null with no target, and
     * while the target is suspended: no winner in its unit, or a pinned shop
     * that is gone or cannot be bought from.
     */
    public function targetBasis(): ?TargetBasis
    {
        $target = $this->effectiveUnitPriceTarget();

        if ($target === null) {
            return null;
        }

        if ($this->unit_price_target_unit === UnitTargetConversion::PACK) {
            $shop = $this->pinnedTargetShop();

            return $shop === null || $shop->current_price === null
                ? null
                : new TargetBasis(UnitTargetConversion::PACK, $target, $shop, (float) $shop->current_price, (string) $shop->current_price);
        }

        $packs = $this->comparablePacks();
        $shop = self::bestValueAmong($this->eligibleShops(), $packs);
        // Two figures on purpose: the unrounded one decides, the rounded one
        // is what the latch stores and the notification prints. Deciding on
        // the rounded one fired alerts on prices that only rounded down onto
        // the target.
        $value = $shop === null ? null : $packs->unitPriceValueOf($shop);
        $price = $shop === null ? null : $packs->unitPriceOf($shop);
        $unit = $packs->unit();

        if ($shop === null || $value === null || $price === null || $unit === null) {
            return null;
        }

        return new TargetBasis($unit, $target, $shop, $value, $price);
    }

    /** The shop a `pack` target compares with, while a shopper can buy from it. */
    public function pinnedTargetShop(): ?Shop
    {
        if ($this->unit_price_target_shop_id === null) {
            return null;
        }

        return $this->eligibleShops()->first(fn (Shop $shop): bool => $shop->id === $this->unit_price_target_shop_id);
    }

    /**
     * The shop the product was added with: the oldest one that is not a
     * link, a shop still tracked before one that is not. A target set per
     * pack before the product had a size meant that shop's pack.
     */
    public function firstAddedShop(): ?Shop
    {
        $tracked = fn (Shop $shop): int => $shop->active && $shop->health !== ShopHealth::Dead ? 0 : 1;

        return $this->shops
            ->reject(fn (Shop $shop): bool => $shop->isReference())
            ->sort(fn (Shop $a, Shop $b): int => [$tracked($a), $a->created_at, (string) $a->id] <=> [$tracked($b), $b->created_at, (string) $b->id])
            ->first();
    }

    /**
     * The per-unit target in the unit the product compares in today — the
     * figure every comparison reads. A target with no recorded unit means
     * today's unit, as it always did; one that cannot be expressed in today's
     * unit answers null and does not fire. A `pack` target is the pack price
     * as it is, and null while its pinned shop cannot be bought from.
     */
    public function effectiveUnitPriceTarget(?ComparablePacks $packs = null): ?string
    {
        if ($this->unit_price_target === null) {
            return null;
        }

        if ($this->unit_price_target_unit === null) {
            return (string) $this->unit_price_target;
        }

        if ($this->unit_price_target_unit === UnitTargetConversion::PACK && $this->pinnedTargetShop() === null) {
            return null;
        }

        // Live, not the stored column: that one is as of the last recompute,
        // and a product whose shops have all sold out can resolve another
        // unit since. Only SQL reads the stored figure, and a product with no
        // winner is at no target there either way.
        return UnitTargetConversion::effective((string) $this->unit_price_target, $this->unit_price_target_unit, $packs ?? $this->comparablePacks());
    }

    /** True while the owner's target cannot fire: not expressible in today's unit, or a `pack` target whose shop cannot be bought from. */
    public function isUnitTargetSuspended(?ComparablePacks $packs = null): bool
    {
        return $this->unit_price_target !== null && $this->effectiveUnitPriceTarget($packs) === null;
    }

    public function isPubliclyShared(): bool
    {
        return is_string($this->share_slug) && $this->share_slug !== '';
    }

    public function publicShareUrl(): ?string
    {
        return $this->isPubliclyShared()
            ? route('product.public', ['slug' => $this->share_slug])
            : null;
    }

    /**
     * Hosts reporting a GTIN that differs from another shop's, when the
     * product's shops disagree. Two different identifiers mean the offers
     * are different articles — a wrong-pack offer would otherwise sit in the
     * comparison unnoticed. Pricing is deliberately left alone: a mismatch
     * is reported, never silently excluded.
     *
     * @return list<string>
     */
    public function mismatchedGtinHosts(): array
    {
        $withGtin = $this->shops->filter(
            static fn (Shop $shop): bool => is_string($shop->gtin) && $shop->gtin !== '',
        );

        if ($withGtin->pluck('gtin')->unique()->count() < 2) {
            return [];
        }

        /** @var list<string> $hosts */
        $hosts = $withGtin->pluck('host')->filter()->unique()->sort()->values()->all();

        return $hosts;
    }

    /**
     * The article numbers behind the mismatch warning, sorted, so the owner
     * can hide the warning for exactly this set. A shop that brings a new
     * number makes a new set, and the warning shows again.
     */
    public function gtinWarningKey(): string
    {
        return $this->shops
            ->pluck('gtin')
            ->filter(static fn (mixed $gtin): bool => is_string($gtin) && $gtin !== '')
            ->unique()
            ->sort()
            ->implode(',');
    }

    /** True when the shops disagree on the article number and the owner has not hidden that. */
    public function showsGtinWarning(): bool
    {
        return $this->mismatchedGtinHosts() !== [] && $this->gtin_warning_hidden_for !== $this->gtinWarningKey();
    }

    public function safeImageUrl(): ?string
    {
        return ImageUrl::safe($this->image_url);
    }

    /**
     * Recompute the product's cheapest offer + price. Safe under concurrent
     * CheckShopPrice jobs: locks the product row, writes a new history
     * segment on change, and routes drop detection / latch clear per §5.1.
     *
     * Reference is computed BEFORE the lock so the 30-day window read does
     * not run inside the critical section.
     */
    /**
     * The shop with the lowest price per unit — the best value, which is not
     * always the lowest price: a 370 g bag at EUR 1.99 beats a 200 g bag at
     * EUR 1.69 by a third per kilo.
     *
     * Only shops with a size in the product's comparison unit take part:
     * EUR/kg and EUR/piece are not comparable numbers. See {@see UnitVote}.
     */
    /**
     * The resolver for this product's shops: which of them can be compared per
     * unit, on what size, and why the others cannot.
     */
    public function comparablePacks(): ComparablePacks
    {
        // Every shop gets an answer; only the ones still being tracked get a
        // vote on what this product is measured in. See
        // {@see ComparablePacks::of()}.
        return ComparablePacks::of($this->shops, (string) $this->currency, $this->votingShops(), $this->best_value_pack_unit, countsItems: $this->category?->department()->countsItems() === true);
    }

    /**
     * The shop with the lowest price per unit — the better deal.
     *
     * Computed live rather than read from the column so a caller that has not
     * recomputed still gets an answer; {@see recomputeCheapestShop()} stores the
     * same value under the row lock, and both go through
     * {@see ComparablePacks} so there is one definition of who is eligible.
     */
    public function bestValueShop(?ComparablePacks $packs = null): ?Shop
    {
        return self::bestValueAmong($this->eligibleShops(), $packs ?? $this->comparablePacks());
    }

    /**
     * The shop with the smallest outlay among those a shopper can actually buy
     * from — the same answer {@see recomputeCheapestShop()} stores, computed
     * live.
     *
     * Beside {@see bestValueShop()} on purpose: a surface that needs one of the
     * two answers needs the other from the same eligible set, or it shows a
     * winner nobody else agrees with.
     */
    public function lowestOutlayShop(): ?Shop
    {
        return self::lowestOutlayAmong($this->eligibleShops());
    }

    /**
     * Shops allowed to win either answer: active, not dead, priced, in this
     * product's own currency, and in stock or of unknown stock.
     *
     * Unknown stock still competes — the price is real, and dropping it would
     * hide a shop rather than describe it.
     *
     * @return Collection<int, Shop>
     */
    public function eligibleShops(): Collection
    {
        return $this->votingShops()
            ->filter(fn (Shop $shop): bool => $shop->current_in_stock !== false);
    }

    /**
     * Shops allowed to decide what this product is measured in.
     *
     * Wider than {@see eligibleShops()} by exactly one thing: stock. A shop
     * being out of stock today is a fact about this afternoon, not about what
     * the product is — its 1200 g bag is still a 1200 g bag. Letting stock
     * decide cost a live product its comparison unit the moment its only sized
     * shops sold out, and every shop on it then read as unresolvable with no
     * reason given.
     *
     * Still narrower than every shop: a deactivated or dead row is one nobody
     * tracks any more, and two of those measured in millilitres must not
     * outvote the one live shop measured in grams.
     *
     * @return Collection<int, Shop>
     */
    private function votingShops(): Collection
    {
        return $this->shops->filter(fn (Shop $shop): bool => $shop->active
            && $shop->health !== ShopHealth::Dead
            && $shop->currency === $this->currency
            && $shop->current_price !== null
            // A link is not an offer. It holds no price, so the line above
            // already bars it; this one says why, and holds if a price ever
            // lands on a row that should not have one.
            && ! $shop->isReference()
            // A price quoted without VAT, or shown only to trade accounts,
            // is not a price anyone here pays. It is lower than every
            // complete price beside it, so left in it takes both answers and
            // fires alerts on a figure the shopper cannot act on. Barred from
            // voting on the comparison unit too: the shop is not in the
            // comparison. See {@see ConsumerPriceIssue}.
            && $shop->consumer_price_issue === null);
    }

    /**
     * The unit a drop is measured in — null unless some shop can actually be
     * crowned in it.
     *
     * A product can resolve a comparison unit and still have nobody to compare:
     * every sized shop out of stock, or the only candidates carrying inherited
     * sizes, which may not win. Calling that "compares per unit" would leave the
     * product with no basis price at all and stop its alerts without a word. It
     * falls back to pack prices instead, which is what it did before this
     * feature existed.
     */
    public function dropComparisonUnit(): ?string
    {
        $packs = $this->comparablePacks();

        return $packs->cheapestPerUnit($this->eligibleShops()) === null ? null : $packs->unit();
    }

    /**
     * @param  Collection<int, Shop>  $candidates
     */
    private static function bestValueAmong(Collection $candidates, ComparablePacks $packs): ?Shop
    {
        return $packs->cheapestPerUnit($candidates);
    }

    /** The best-value winner's own pack size, as last recomputed. */
    public function bestValuePackSize(): ?PackSize
    {
        if ($this->best_value_pack_quantity === null || ! is_string($this->best_value_pack_unit)) {
            return null;
        }

        return PackSize::of((float) $this->best_value_pack_quantity, $this->best_value_pack_unit);
    }

    /**
     * The winning price in the basis a drop is measured in: per unit while the
     * product has a comparison unit, per pack otherwise.
     *
     * One accessor rather than a branch at each call site, because the whole
     * detection path — direction, reference, recovery, the duplicate latch —
     * has to agree on the basis or a fall in one reads as a rise in the other.
     */
    public function dropBasisPrice(?string $unit): ?string
    {
        if ($unit === null) {
            return $this->cheapest_price === null ? null : (string) $this->cheapest_price;
        }

        $size = $this->bestValuePackSize();

        // The unit has to be the one this product is actually stored in. A
        // caller holding a unit from somewhere else — an older event, a
        // reference computed before a shop changed its pack — would otherwise
        // get a number in the wrong scale rather than no number at all.
        if ($size === null || $size->unit !== $unit || $this->best_value_price === null) {
            return null;
        }

        return $size->unitPriceFor((string) $this->best_value_price);
    }

    /** The pack price of whichever shop the basis is measured on. */
    public function winningPackPrice(?string $unit): ?string
    {
        $price = $unit === null ? $this->cheapest_price : $this->best_value_price;

        return $price === null ? null : (string) $price;
    }

    /**
     * @param  Collection<int, Shop>  $candidates
     */
    public static function lowestOutlayAmong(Collection $candidates): ?Shop
    {
        return $candidates
            ->sort(fn (Shop $a, Shop $b): int => [(float) $a->current_price, $a->created_at, (string) $a->id]
                <=> [(float) $b->current_price, $b->created_at, (string) $b->id])
            ->first();
    }

    /**
     * @param  bool  $sizesChanged  Only a pack size changed, such as one Jev confirmed: no price moved, so nothing is detected.
     */
    public function recomputeCheapestShop(?int $triggeringPriceCheckId = null, bool $sizesChanged = false): void
    {
        // Computed before the lock and handed to both branches below: the
        // 30-day window read is a segment query plus a price_checks count,
        // and it has no business inside the critical section.
        $reference = app(Reference::class)->compute($this);

        DB::transaction(function () use ($triggeringPriceCheckId, $reference, $sizesChanged): void {
            $locked = self::query()->lockForUpdate()->find($this->id);

            if ($locked === null) {
                return;
            }

            $previousOfferId = $locked->cheapest_shop_id;
            $previousPrice = $locked->cheapest_price === null
                ? null
                : (string) $locked->cheapest_price;

            // Ordering happens in PHP rather than SQL: a unit price is not a
            // column, and a size inherited from siblings is not on the row at
            // all. The tie-break moves with it — among equal prices the offer
            // added first wins, with `id` as a final lexicographic guarantee.
            // Without it the engine picked either row arbitrarily on each
            // recompute, generating spurious `product_cheapest_history`
            // segments and re-anchoring drop detection.
            $locked->setRelation('shops', $locked->shops()->get());
            $candidates = $locked->eligibleShops();
            $packs = $locked->comparablePacks();

            $cheapest = self::lowestOutlayAmong($candidates);
            $bestValue = self::bestValueAmong($candidates, $packs);
            $bestValueSize = $bestValue === null ? null : $packs->for($bestValue)?->size;

            // Null when nobody can be crowned, which puts this recompute back on
            // pack prices rather than leaving it with no basis at all.
            $basisUnit = $bestValue === null ? null : $packs->unit();

            $newOfferId = $cheapest?->id;
            $newPrice = $cheapest?->current_price === null
                ? null
                : (string) $cheapest->current_price;
            $singleItemPrice = $cheapest?->singleItemPrice();
            $bundleOffer = $cheapest?->liveBundleOffer();

            $openSegment = ProductCheapestHistory::query()
                ->where('product_id', $locked->id)
                ->whereNull('ended_at')
                ->latest('id')
                ->first();

            $previousBestValueId = $locked->best_value_shop_id;
            $previousBasis = $locked->dropBasisPrice($basisUnit);
            $previousBestValuePack = $locked->winningPackPrice($basisUnit);
            $previousBestValueSize = $locked->bestValuePackSize();
            $bestValuePrice = $bestValue?->current_price === null
                ? null
                : (string) $bestValue->current_price;

            self::stampUnitBasis($locked, $packs);
            self::convertPackTarget($locked, $packs);

            $locked->forceFill([
                'cheapest_shop_id' => $newOfferId,
                'cheapest_price' => $newPrice,
                'best_value_shop_id' => $bestValue?->id,
                'best_value_price' => $bestValuePrice,
                'best_value_pack_quantity' => $bestValueSize?->quantity,
                'best_value_pack_unit' => $bestValueSize?->unit,
                'unit_price_target_effective' => UnitTargetConversion::effective(
                    $locked->unit_price_target === null ? null : (string) $locked->unit_price_target,
                    $locked->unit_price_target_unit,
                    $packs,
                ),
            ])->save();

            // The reference was computed before the lock, and a sibling check on
            // another shop can change a pack size in between — enough to flip
            // the product's comparison unit. Evaluating a pack-basis reference
            // against a unit-basis price is a category error, so a mismatched
            // pair skips detection entirely and the next recompute gets a
            // consistent one.
            if ($reference !== null && $reference->unit !== $basisUnit) {
                $reference = null;
            }

            $newBasis = $locked->dropBasisPrice($basisUnit);
            $newBasisPack = $locked->winningPackPrice($basisUnit);

            // Someone correcting a pack size is not a price moving. The same
            // shop, the same money, a different amount: the unit price changes
            // by whatever the correction was, which reads as a spectacular drop
            // or rise and is neither. The segment is still written — history
            // has to stay faithful — but nothing is detected on it.
            $sizeCorrection = $sizesChanged || $previousBestValueId !== null
                && $previousBestValueId === $bestValue?->id
                && $previousBestValuePack === $newBasisPack
                && $previousBestValueSize?->isSameSizeAs($bestValueSize) === false;

            // Before the `$changed` gate on purpose: a confirming reading is
            // the same price again, so it changes nothing and never reaches
            // the detector call at the bottom of this transaction.
            if ($reference !== null && $newBasis !== null && $newOfferId !== null && ! $sizeCorrection) {
                app(DetectDrop::class)->confirmLargeDrop($locked, $newBasis, $triggeringPriceCheckId, $reference);
            }

            $changed = $previousOfferId !== $newOfferId
                || $previousBestValueId !== $bestValue?->id
                || $previousBestValuePack !== $newBasisPack
                || $previousBestValueSize?->isSameSizeAs($bestValueSize) === false
                || $previousPrice !== $newPrice
                || $openSegment?->singleItemPrice() !== $singleItemPrice
                || $openSegment?->bundleOffer()?->quantity !== $bundleOffer?->quantity
                || $openSegment?->bundleOffer()?->totalPrice !== $bundleOffer?->totalPrice;

            if (! $changed) {
                return;
            }

            ProductCheapestHistory::query()
                ->where('product_id', $locked->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => now()]);

            ProductCheapestHistory::create([
                'product_id' => $locked->id,
                'cheapest_shop_id' => $newOfferId,
                'cheapest_price' => $newPrice,
                'best_value_shop_id' => $bestValue?->id,
                'best_value_price' => $bestValuePrice,
                'pack_quantity' => $bestValueSize?->quantity,
                'pack_unit' => $bestValueSize?->unit,
                'single_item_price' => $singleItemPrice,
                'bundle_quantity' => $bundleOffer?->quantity,
                'bundle_total_price' => $bundleOffer?->totalPrice,
                'started_at' => now(),
                'ended_at' => null,
                'triggering_price_check_id' => $triggeringPriceCheckId,
            ]);

            if ($sizeCorrection) {
                // The latch holds a unit price from before the correction, in
                // the same unit and so not caught by the basis check. A size
                // fixed from 660 g to 55 g multiplies every unit price by twelve
                // and the stale, far lower latch would then suppress every real
                // drop until a price rise cleared it.
                app(DetectDrop::class)->clearLatchIfRecovered($locked, newPrice: null, reference: null);

                return;
            }

            // Direction is read in the drop's own basis. On the pack basis it
            // is the old question; on the unit basis a bigger pack that costs
            // more money can still be the better deal, and asking the pack
            // price would send that fall down the recovery branch instead.
            $direction = self::compareDirection($previousBasis, $newBasis);
            $detector = app(DetectDrop::class);

            match ($direction) {
                'down' => $detector($locked, $triggeringPriceCheckId, $reference),
                'up', 'null' => $detector->clearLatchIfRecovered($locked, $newBasis, $reference),
                default => null,
            };
        });

        $this->refresh();
    }

    /**
     * Records the unit of a target or latch from before units were recorded:
     * the unit the product compared in until this recompute, which is the one
     * it was read in. Never the unit this recompute just moved to: a €0.25
     * target read per piece would become €0.25 a kilo. A lone latch on a
     * product that compared in no unit takes the unit it compares in now.
     *
     * A target from while the product compared in no unit was typed as a
     * price for a pack. It becomes a `pack` target on the shop the product
     * was added with, and {@see convertPackTarget()} turns it into a price
     * per unit once that shop has a size.
     */
    private static function stampUnitBasis(self $locked, ComparablePacks $packs): void
    {
        $previous = $locked->best_value_pack_unit;
        $columns = [];

        if ($locked->unit_price_target !== null && $locked->unit_price_target_unit === null) {
            $columns['unit_price_target_unit'] = $previous ?? UnitTargetConversion::PACK;

            if ($previous === null) {
                $columns['unit_price_target_shop_id'] = $locked->firstAddedShop()?->id;
            }
        }

        // A latch beside a `pack` target was armed on that shop's price.
        $targetUnit = $columns['unit_price_target_unit'] ?? $locked->unit_price_target_unit;
        $latchUnit = $previous ?? ($targetUnit === UnitTargetConversion::PACK ? UnitTargetConversion::PACK : $packs->unit());

        if ($locked->unit_price_notified !== null && $locked->unit_price_notified_unit === null && $latchUnit !== null) {
            $columns['unit_price_notified_unit'] = $latchUnit;
        }

        if ($columns === []) {
            return;
        }

        self::query()->whereKey($locked->id)->update($columns);
        $locked->forceFill($columns)->syncOriginalAttributes(array_keys($columns));
    }

    /**
     * Turns a `pack` target into a price per unit once the pinned shop has a
     * size of its own in the product's unit. Never on another shop's size:
     * shops sell different packs, and a 12-pack's price divided by one bar's
     * weight would be wrong for good. The owner's number is rewritten once,
     * and logged so a wrong rewrite can be repaired. A latch on the pack price
     * is turned into the same unit on the same size, so the offer the owner
     * heard about stays heard and a lower one is news.
     */
    private static function convertPackTarget(self $locked, ComparablePacks $packs): void
    {
        if ($locked->unit_price_target_unit !== UnitTargetConversion::PACK || $locked->unit_price_target === null) {
            return;
        }

        $unit = $packs->unit();
        $shop = $locked->shops->first(fn (Shop $shop): bool => $shop->id === $locked->unit_price_target_shop_id);
        $pack = $shop === null ? null : $packs->for($shop);
        $size = $pack?->isOwnSize() === true ? $pack->size : null;

        if ($unit === null || $size === null || $size->unit !== $unit) {
            return;
        }

        $perUnit = UnitTargetMath::fromPackPrice((string) $locked->unit_price_target, UnitTargetMath::perPack($size));

        if ($perUnit === null) {
            return;
        }

        Log::info('Pack target turned into a price per unit', [
            'product_id' => $locked->id,
            'shop_id' => $locked->unit_price_target_shop_id,
            'pack_target' => (string) $locked->unit_price_target,
            'pack_size' => $size->quantity . ' ' . $size->unit,
            'unit_target' => $perUnit,
            'unit' => $unit,
        ]);

        $heardAt = $locked->unit_price_notified !== null && $locked->unit_price_notified_unit === UnitTargetConversion::PACK
            ? UnitTargetMath::fromPackPrice((string) $locked->unit_price_notified, UnitTargetMath::perPack($size))
            : null;
        $heardOn = $locked->unit_price_notified_at;

        // The target saves on its own: `booted()` clears the latch with it.
        $locked->forceFill([
            'unit_price_target' => $perUnit,
            'unit_price_target_unit' => $unit,
            'unit_price_target_shop_id' => null,
            'unit_price_target_effective' => $perUnit,
        ])->save();

        if ($heardAt !== null) {
            $locked->forceFill(['unit_price_notified' => $heardAt, 'unit_price_notified_unit' => $unit, 'unit_price_notified_at' => $heardOn])->save();
        }
    }

    /**
     * Compare two nullable decimal-string prices.
     * Returns 'down' / 'up' / 'null' / 'unchanged'.
     */
    private static function compareDirection(?string $previous, ?string $new): string
    {
        if ($previous === null && $new === null) {
            return 'unchanged';
        }

        if ($previous !== null && $new === null) {
            return 'null';
        }

        if ($previous === null) {
            return 'down';
        }

        $cmp = bccomp(
            Numeric::str($new),
            Numeric::str($previous),
            self::BC_SCALE,
        );

        return match (true) {
            $cmp < 0 => 'down',
            $cmp > 0 => 'up',
            default => 'unchanged',
        };
    }
}
