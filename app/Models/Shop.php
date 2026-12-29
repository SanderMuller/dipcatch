<?php declare(strict_types=1);

namespace App\Models;

use App\Actions\Shops\SaveOwnerPackSize;
use App\Enums\ConsumerPriceIssue;
use App\Enums\PackExclusion;
use App\Enums\ProbeFailure;
use App\Enums\ScrapeStatus;
use App\Enums\ShopHealth;
use App\Enums\ShopKind;
use App\Jobs\ConfirmPackSize;
use App\PriceAdapters\BundleOffer;
use App\PriceAdapters\ConditionalOffer;
use App\PriceAdapters\PromotionWindow;
use App\Support\Favicon;
use App\Support\ImageUrl;
use App\Support\NotAShop;
use App\Support\PackSize;
use App\Support\PriceVerdicts;
use App\Support\ShopNames;
use App\Support\UrlNormalizer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property bool|null $current_in_stock True in stock, false out of stock, null when the shop's page did not say.
 * @property ShopHealth $health
 * @property ScrapeStatus $last_status
 * @property string|null $pack_quantity
 * @property string|null $pack_unit
 * @property string|null $gtin
 * @property string|null $conditional_price
 * @property string|null $conditional_label
 * @property CarbonInterface|null $conditional_starts_at
 * @property CarbonInterface|null $conditional_ends_at
 * @property CarbonInterface|null $promotion_starts_at
 * @property CarbonInterface|null $promotion_ends_at
 * @property string|null $promotion_label
 * @property string|null $current_price
 * @property string|null $single_item_price
 * @property int|null $bundle_quantity
 * @property string|null $bundle_total_price
 * @property CarbonInterface|null $repointed_at When this offer was last pointed at a different URL.
 * @property CarbonInterface|null $last_checked_at Stamped by every attempt, a failed one included.
 * @property CarbonInterface|null $last_success_at Stamped only when a price was actually read.
 * @property int $consecutive_failures Reset to zero by any successful read.
 * @property ShopKind $kind Read on a schedule, or kept as a link — see {@see ShopKind}.
 * @property string|null $unreadable_reason Why the link was kept: the wall the page hit, or `not_a_shop` for a comparison site.
 * @property CarbonInterface|null $retried_at When a reference shop was last asked again.
 * @property ConsumerPriceIssue|null $consumer_price_issue Why this is not a price a shopper can pay.
 * @property string|null $consumer_price_note The words the page used to say so.
 * @property string|null $claimed_regular_price The price the shop says it charged before the discount.
 * @property string|null $confirmed_pack_quantity A pack size Jev confirmed for a page that states none.
 * @property string|null $confirmed_pack_unit
 * @property string|null $pack_check_key The page and size Jev was last asked about.
 * @property CarbonInterface|null $pack_checked_at
 * @property string|null $alt_pack_quantity A second size the page states for the same pack, in another unit than `pack_unit`.
 * @property string|null $alt_pack_unit
 * @property string|null $alt_pack_check_key The page and the two sizes Jev was last asked about.
 * @property bool|null $alt_pack_confirmed Jev's answer about the second size: null not asked, true confirmed, false rejected.
 * @property CarbonInterface|null $alt_pack_since When the second size was stored or confirmed.
 * @property string|null $owner_pack_quantity How much is in the pack, as the owner stated it for a page that states no size.
 * @property string|null $owner_pack_unit
 */
#[Unguarded]
final class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory, HasUuids;

    /**
     * Always false, as `HasUuids` answers too, but without building an array:
     * Eloquent asks this on every attribute read, tens of thousands of times
     * on a page with many products.
     */
    public function getIncrementing(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'initial_price' => 'decimal:2',
            'current_price' => 'decimal:2',
            'single_item_price' => 'decimal:2',
            'bundle_quantity' => 'integer',
            'bundle_total_price' => 'decimal:2',
            'claimed_regular_price' => 'decimal:2',
            'pack_quantity' => 'decimal:2',
            'confirmed_pack_quantity' => 'decimal:2',
            'pack_checked_at' => 'datetime',
            'alt_pack_quantity' => 'decimal:2',
            'owner_pack_quantity' => 'decimal:2',
            'alt_pack_confirmed' => 'boolean',
            'alt_pack_since' => 'datetime',
            'conditional_price' => 'decimal:2',
            'conditional_starts_at' => 'datetime',
            'conditional_ends_at' => 'datetime',
            'promotion_starts_at' => 'datetime',
            'promotion_ends_at' => 'datetime',
            'initial_checked_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'last_success_at' => 'datetime',
            'repointed_at' => 'datetime',
            'current_in_stock' => 'boolean',
            'consumer_price_issue' => ConsumerPriceIssue::class,
            'kind' => ShopKind::class,
            'retried_at' => 'datetime',
            'active' => 'boolean',
            'health' => ShopHealth::class,
            'last_status' => ScrapeStatus::class,
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $shop): void {
            if (! is_string($shop->url) || $shop->url === '') {
                return;
            }

            $normalized = UrlNormalizer::normalize($shop->url);
            $shop->url_hash = UrlNormalizer::hash($normalized);
            $shop->host = UrlNormalizer::normalizeHost(parse_url($normalized, PHP_URL_HOST) ?: '');
        });

        // A repoint moves the verdict's history. The cache stamp already covers
        // a new pack size, and the next check clears it too: this is a guard.
        self::updated(static fn (self $shop) => PriceVerdicts::forget($shop->id));
    }

    /**
     * Apply a manually-edited URL: re-normalize, recompute url_hash + host,
     * and reset the failure counters / health so a user-initiated URL fix
     * unblocks an offer that had previously gone dead. Returns true when
     * the URL actually changed.
     * A comparison link pointed at a real shop becomes a tracked shop again.
     */
    public function updateUrl(string $normalized): bool
    {
        $newHash = UrlNormalizer::hash($normalized);

        if ($newHash === $this->url_hash) {
            return false;
        }

        $this->forceFill([
            'url' => $normalized,
            'url_hash' => $newHash,
            'host' => UrlNormalizer::normalizeHost(parse_url($normalized, PHP_URL_HOST) ?: ''),
            'consecutive_failures' => 0,
            'consecutive_5xx_failures' => 0,
            'last_status' => ScrapeStatus::Pending,
            'last_error' => null,
            'health' => ShopHealth::Ok,
            'active' => true,
            // Drop URL-blind hints so the next probe re-runs the full chain.
            // Stale selectors / variant keys would otherwise match the first
            // element on the new page (e.g. zooplus user-selector pinned to
            // `[data-zta="reducedPriceAmount"]` always picks the first
            // variant regardless of ?activeVariant). Host adapters that key
            // on URL (ZooplusAdapter, JsonLdAdapter) then pick up.
            'price_selector' => null,
            'title_selector' => null,
            'image_selector' => null,
            'variant_key' => null,
            'image_url' => null,
            // A different product means a different pack: a stale size would
            // price the new offer wrongly until the next successful check.
            'pack_quantity' => null,
            'pack_unit' => null,
            // A size Jev confirmed belongs to the page it read.
            'confirmed_pack_quantity' => null,
            'confirmed_pack_unit' => null,
            'pack_check_key' => null,
            'pack_checked_at' => null,
            'alt_pack_quantity' => null,
            'alt_pack_unit' => null,
            'alt_pack_check_key' => null,
            'alt_pack_confirmed' => null,
            'alt_pack_since' => null,
            // The owner said what this page's pack held, not the new one's.
            'owner_pack_quantity' => null,
            'owner_pack_unit' => null,
            'gtin' => null,
            // Until the next successful check this offer has no known price,
            // and a leftover one keeps it eligible for
            // `Product::recomputeCheapestShop()`. The stock flag is null, not
            // false: the new page has not said either way yet.
            'current_price' => null,
            'single_item_price' => null,
            'bundle_quantity' => null,
            'bundle_total_price' => null,
            'current_in_stock' => null,
            'conditional_price' => null,
            'conditional_label' => null,
            'conditional_starts_at' => null,
            'conditional_ends_at' => null,
            'promotion_starts_at' => null,
            'promotion_ends_at' => null,
            'promotion_label' => null,
            // The claim was about the old page's discount.
            'claimed_regular_price' => null,
            // Nothing has read the URL this offer now points at. Keeping the
            // old timestamps showed a "Last read" and a "Last checked" that
            // belonged to the previous page, and let the offer coast on the
            // previous page's success in `LastSuccessfulScrapeCheck`. A null
            // check time also puts the offer at the front of the recheck
            // queue, which is where an offer with no price belongs.
            'last_success_at' => null,
            'last_checked_at' => null,
            // The line drawn through this offer's cheapest-history segments:
            // everything before it priced whatever the old URL sold, so
            // `Reference` stops reading it. See {@see ProductCheapestHistory}.
            'repointed_at' => now(),
        ]);

        // A comparison site kept as a link and pointed at a real shop is a
        // shop again: the check that follows reads it like any other.
        if ($this->isComparisonLink() && ! NotAShop::covers((string) $this->host)) {
            $this->forceFill(['kind' => ShopKind::Tracked, 'unreadable_reason' => null]);
        }

        $this->save();

        return true;
    }

    /**
     * Turns a shop on a comparison-site host into a reference link with no
     * current price, and recomputes the product's cheapest shop: the page
     * states another shop's price. Price checks stay. Re-checks the host
     * under the row lock. Returns whether it converted the row; false for a
     * row that is already a reference.
     */
    public function keepAsComparisonLink(): bool
    {
        // Most rows are shops: no lock for them.
        if (! NotAShop::covers((string) $this->host)) {
            return false;
        }

        $converted = DB::transaction(function (): bool {
            $locked = self::query()->lockForUpdate()->find($this->id);

            if ($locked === null || $locked->isReference() || ! NotAShop::covers((string) $locked->host)) {
                return false;
            }

            $locked->forceFill([
                'kind' => ShopKind::Reference,
                'unreadable_reason' => ProbeFailure::NotAShop->value,
                'current_price' => null,
                'current_in_stock' => null,
                'single_item_price' => null,
                'bundle_quantity' => null,
                'bundle_total_price' => null,
                'conditional_price' => null,
                'conditional_label' => null,
                'conditional_starts_at' => null,
                'conditional_ends_at' => null,
                'promotion_starts_at' => null,
                'promotion_ends_at' => null,
                'promotion_label' => null,
                'claimed_regular_price' => null,
                'consumer_price_issue' => null,
                'consumer_price_note' => null,
            ])->save();

            $locked->product?->recomputeCheapestShop();

            return true;
        });

        if ($converted) {
            $this->refresh();
        }

        return $converted;
    }

    /**
     * Whether this row still tracks the page `$read` was loaded for: the same
     * URL, the same kind, and not a comparison site since.
     */
    public function stillTracks(self $read): bool
    {
        return $this->url_hash === $read->url_hash
            && $this->kind === $read->kind
            && ! NotAShop::covers((string) $this->host);
    }

    public function isComparisonLink(): bool
    {
        return $this->isReference() && $this->unreadable_reason === ProbeFailure::NotAShop->value;
    }

    /** The note a link carries, or null for a shop DipCatch reads. */
    public function linkNote(): ?string
    {
        return $this->isComparisonLink()
            ? 'Comparison site. DipCatch tracks the shops it lists, not this page.'
            : $this->kind->note();
    }

    /**
     * Normalized unit price (per kg / l / piece) for the current pack price,
     * or null when either the price or the pack size is unknown. A plain
     * method, not an accessor — UI callers invoke it explicitly.
     */
    public function unitPrice(): ?string
    {
        return $this->unitPriceFor($this->current_price);
    }

    /**
     * Any amount stated per unit at this shop's pack size — a past price as
     * readily as the current one.
     */
    public function unitPriceFor(mixed $price): ?string
    {
        if (! is_string($price) && ! is_numeric($price)) {
            return null;
        }

        return $this->comparableSize()?->unitPriceFor((string) $price);
    }

    /**
     * The current unit price unrounded, for a caller that compares it rather
     * than prints it. Two decimals cannot separate two shops selling the same
     * tablet at prices 18% apart.
     */
    public function unitPriceValue(): ?float
    {
        $price = $this->current_price;

        if (! is_string($price) && ! is_numeric($price)) {
            return null;
        }

        return $this->comparableSize()?->unitPriceValueFor((string) $price);
    }

    /**
     * `/kg`, `/l` or `/piece` — null whenever {@see unitPrice()} is null, so
     * no orphan label renders next to a missing price.
     */
    public function unitPriceLabel(): ?string
    {
        return $this->unitPrice() === null ? null : $this->comparableSize()?->label();
    }

    /**
     * The size this shop's prices are compared by: the page's own, the one
     * the owner stated, or one
     * Jev confirmed for a page that states none. Not a borrowed size.
     */
    public function comparableSize(): ?PackSize
    {
        return $this->ownOrOwnerPackSize() ?? $this->confirmedPackSize();
    }

    /**
     * The advertised offer only some shoppers can claim, while its window is
     * open. An offer whose window has closed reads as none: it is no longer
     * something the shopper can act on.
     */
    public function conditionalOffer(): ?ConditionalOffer
    {
        $price = $this->conditional_price;
        $label = $this->conditional_label;

        if ($price === null || ! is_string($label) || $label === '') {
            return null;
        }

        $offer = new ConditionalOffer(
            price: (string) $price,
            label: $label,
            startsAt: $this->conditional_starts_at?->toImmutable(),
            endsAt: $this->conditional_ends_at?->toImmutable(),
        );

        return $offer->isLive() ? $offer : null;
    }

    /**
     * How long the shop says this price runs. Unlike a conditional offer,
     * an expired window is still returned: that a promotion has ended is
     * exactly what makes the price on screen worth doubting.
     */
    public function promotionWindow(): ?PromotionWindow
    {
        $endsAt = $this->promotion_ends_at;

        if ($endsAt === null) {
            return null;
        }

        return PromotionWindow::make(
            endsAt: $endsAt->toImmutable(),
            startsAt: $this->promotion_starts_at?->toImmutable(),
            label: $this->promotion_label,
        );
    }

    public function singleItemPrice(): ?string
    {
        $price = $this->single_item_price ?? $this->current_price;

        return $price === null ? null : (string) $price;
    }

    public function bundleOffer(): ?BundleOffer
    {
        return BundleOffer::stored(
            $this->bundle_quantity,
            $this->bundle_total_price,
            $this->singleItemPrice(),
        );
    }

    public function liveBundleOffer(): ?BundleOffer
    {
        $offer = $this->bundleOffer();

        return $offer !== null && $offer->isTrackedAt($this->current_price) ? $offer : null;
    }

    /**
     * When this shop's stored price was last actually read.
     *
     * Not `last_checked_at`, which a failed attempt stamps too. A shop failing
     * for a week reads as "checked two hours ago" beside a week-old price, and
     * nothing on the page said otherwise — the price simply stops moving and
     * looks current while it does.
     */
    public function priceReadAt(): ?CarbonImmutable
    {
        return $this->last_success_at?->toImmutable();
    }

    /**
     * Whether the most recent attempts to read this shop have failed.
     *
     * `consecutive_failures` is reset to zero by any successful read, so a
     * non-zero count means every attempt since the stored price was written has
     * failed.
     */
    public function readsAreFailing(): bool
    {
        return $this->consecutive_failures > 0;
    }

    /**
     * One sentence a shopper can act on, or null when this shop's price is a
     * price they can pay.
     *
     * Not a {@see PackExclusion}: that enum's reasons keep a shop
     * competing for the lowest-price answer, and a price quoted without VAT is
     * not a lower price — it is an incomplete one.
     */
    public function notAConsumerPriceReason(): ?string
    {
        return $this->consumer_price_issue?->label();
    }

    /**
     * A link, kept because its page could not be read.
     *
     * It holds no price, so it cannot reach either answer — {@see
     * Product::votingShops()} bars it, and would bar it anyway for having no
     * price. Both guards on purpose: the one that reads the kind says what is
     * meant, and the one that reads the price is what holds if a price ever
     * arrives on a row that should not have one.
     */
    public function isReference(): bool
    {
        return $this->kind === ShopKind::Reference;
    }

    /**
     * Shops whose price DipCatch reads.
     *
     * A scope rather than a condition repeated at each call site: every query
     * that dispatches a price check has to exclude the links, and a new one
     * that forgets would spend a fetch on a page known to refuse it and then
     * count the refusal against the row's health until it died.
     *
     * @param  EloquentQueryBuilder<Shop>  $query
     * @return EloquentQueryBuilder<Shop>
     */
    #[Scope]
    protected function tracked(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        return $query->where('kind', ShopKind::Tracked->value);
    }

    /**
     * Tracked shops on a product that is not paused, whatever their health.
     *
     * Not filtered on the shop's own `active` flag: the job clears it in the
     * same write that marks a shop dead, so a filter on it hides every shop
     * the job killed.
     *
     * @param  EloquentQueryBuilder<Shop>  $query
     * @return EloquentQueryBuilder<Shop>
     */
    #[Scope]
    protected function onActiveProducts(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        return $query
            ->tracked()
            ->whereHas('product', fn (EloquentQueryBuilder $product): EloquentQueryBuilder => $product->where('active', true));
    }

    /**
     * Shops the scheduler rechecks. Use this rather than a copy of the chain.
     *
     * @param  EloquentQueryBuilder<Shop>  $query
     * @return EloquentQueryBuilder<Shop>
     */
    #[Scope]
    protected function scheduled(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        return $query
            ->onActiveProducts()
            ->where('active', true)
            ->where('health', '!=', ShopHealth::Dead->value);
    }

    public function faviconUrl(): string
    {
        return Favicon::url($this->host);
    }

    /** What the app calls this shop: its name, or its host when DipCatch knows none. */
    public function displayName(): string
    {
        return ShopNames::label((string) $this->host);
    }

    /** The size this shop's own page states, before any comparison with its siblings. */
    public function packSize(): ?PackSize
    {
        if ($this->pack_quantity === null || $this->pack_unit === null) {
            return null;
        }

        return PackSize::of((float) $this->pack_quantity, $this->pack_unit);
    }

    /** The size the owner stated for the pack they buy here; see {@see SaveOwnerPackSize}. */
    public function ownerPackSize(): ?PackSize
    {
        if ($this->owner_pack_quantity === null || $this->owner_pack_unit === null) {
            return null;
        }

        return PackSize::of((float) $this->owner_pack_quantity, $this->owner_pack_unit);
    }

    /** Whether the owner's size is the one compared: the page states no readable size. */
    public function isOwnerSized(): bool
    {
        return $this->packSize() === null && $this->ownerPackSize() !== null;
    }

    /**
     * The size the page states, or else the one the owner stated. The page's
     * own wins once it states one; the owner's comes back if it stops.
     */
    public function ownOrOwnerPackSize(): ?PackSize
    {
        return $this->packSize() ?? $this->ownerPackSize();
    }

    /** The second size this page states for the same pack, in another unit. */
    public function altPackSize(): ?PackSize
    {
        if ($this->alt_pack_quantity === null || $this->alt_pack_unit === null) {
            return null;
        }

        return PackSize::of((float) $this->alt_pack_quantity, $this->alt_pack_unit);
    }

    /** A size Jev confirmed for this page, which states none itself; see {@see ConfirmPackSize}. */
    public function confirmedPackSize(): ?PackSize
    {
        if ($this->confirmed_pack_quantity === null || $this->confirmed_pack_unit === null) {
            return null;
        }

        return PackSize::of((float) $this->confirmed_pack_quantity, $this->confirmed_pack_unit);
    }

    public function safeImageUrl(): ?string
    {
        return ImageUrl::safe($this->image_url);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<PriceCheck, $this>
     */
    public function priceChecks(): HasMany
    {
        return $this->hasMany(PriceCheck::class);
    }

    /**
     * @return HasMany<PriceDropEvent, $this>
     */
    public function triggeredDropEvents(): HasMany
    {
        return $this->hasMany(PriceDropEvent::class, 'triggered_by_shop_id');
    }
}
