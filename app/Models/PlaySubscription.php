<?php declare(strict_types=1);

namespace App\Models;

use App\Billing\GooglePlay\PlayRefusal;
use Carbon\CarbonImmutable;
use Database\Factories\PlaySubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pro bought through Google Play, as Google described it at the last sync.
 *
 * `state` keeps Google's own word, so a state Google adds later is stored and
 * gives nothing.
 *
 * @property int $id
 * @property int $user_id
 * @property string $product_id
 * @property string|null $base_plan_id
 * @property string $purchase_token
 * @property string|null $linked_purchase_token The purchase this one replaced.
 * @property string $state
 * @property CarbonImmutable|null $expires_at
 * @property bool $auto_renewing
 * @property string|null $latest_order_id
 * @property CarbonImmutable|null $acknowledged_at
 * @property PlayRefusal|null $refused_reason Set once: Google refunds the purchase, because nobody acknowledges it.
 * @property CarbonImmutable|null $refusal_told_at When the app was told about the refund.
 * @property CarbonImmutable $synced_at
 * @property CarbonImmutable|null $replaced_at When a later purchase took its place, maybe on another account. It gives nothing any more.
 * @property-read User $user
 */
#[Unguarded]
#[Hidden(['purchase_token', 'linked_purchase_token'])]
final class PlaySubscription extends Model
{
    /** @use HasFactory<PlaySubscriptionFactory> */
    use HasFactory;

    public const string STATE_PENDING = 'SUBSCRIPTION_STATE_PENDING';

    public const string STATE_ACTIVE = 'SUBSCRIPTION_STATE_ACTIVE';

    public const string STATE_CANCELED = 'SUBSCRIPTION_STATE_CANCELED';

    public const string STATE_IN_GRACE_PERIOD = 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD';

    public const string STATE_ON_HOLD = 'SUBSCRIPTION_STATE_ON_HOLD';

    public const string STATE_PAUSED = 'SUBSCRIPTION_STATE_PAUSED';

    public const string STATE_EXPIRED = 'SUBSCRIPTION_STATE_EXPIRED';

    public const string STATE_PENDING_PURCHASE_CANCELED = 'SUBSCRIPTION_STATE_PENDING_PURCHASE_CANCELED';

    /** States a purchase never leaves. */
    public const array ENDED_STATES = [self::STATE_EXPIRED, self::STATE_PENDING_PURCHASE_CANCELED];

    /** Paid for, until `expires_at`. */
    private const array PAID_STATES = [self::STATE_ACTIVE, self::STATE_CANCELED, self::STATE_IN_GRACE_PERIOD];

    /** Not paid, but Google can still charge for it. */
    private const array WAITING_STATES = [self::STATE_ON_HOLD, self::STATE_PAUSED];

    /** How long a renewal may stay unknown here: Google's notification can be late. */
    private const int RENEWAL_LEEWAY_HOURS = 2;

    /** Gives Pro now. The same rule as the `entitled` scope. */
    public function isEntitled(): bool
    {
        if (! $this->counts() || $this->expires_at === null || ! in_array($this->state, self::PAID_STATES, strict: true)) {
            return false;
        }

        return $this->expires_at->isAfter($this->auto_renewing ? self::leewayStart() : now());
    }

    /** Google may still charge for it, so nobody may be sold a second one. The same rule as the `live` scope. */
    public function isLive(): bool
    {
        return $this->isEntitled() || ($this->counts() && in_array($this->state, self::WAITING_STATES, strict: true));
    }

    private function counts(): bool
    {
        return $this->refused_reason === null && $this->replaced_at === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  EloquentQueryBuilder<self>  $query
     */
    #[Scope]
    protected function entitled(EloquentQueryBuilder $query): void
    {
        $query->whereNull('refused_reason')
            ->whereNull('replaced_at')
            ->whereIn('state', self::PAID_STATES)
            ->where(static fn (EloquentQueryBuilder $dates): EloquentQueryBuilder => $dates
                ->where('expires_at', '>', now())
                ->orWhere(static fn (EloquentQueryBuilder $renewing): EloquentQueryBuilder => $renewing
                    ->where('auto_renewing', true)
                    ->where('expires_at', '>', self::leewayStart())));
    }

    /**
     * @param  EloquentQueryBuilder<self>  $query
     */
    #[Scope]
    protected function live(EloquentQueryBuilder $query): void
    {
        $query->where(static fn (EloquentQueryBuilder $live): EloquentQueryBuilder => $live
            ->where(static fn (EloquentQueryBuilder $paid): EloquentQueryBuilder => $paid->entitled())
            ->orWhere(static fn (EloquentQueryBuilder $waiting): EloquentQueryBuilder => $waiting
                ->whereNull('refused_reason')
                ->whereNull('replaced_at')
                ->whereIn('state', self::WAITING_STATES)));
    }

    private static function leewayStart(): CarbonImmutable
    {
        return CarbonImmutable::now()->subHours(self::RENEWAL_LEEWAY_HOURS);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'auto_renewing' => 'boolean',
            'acknowledged_at' => 'datetime',
            'refused_reason' => PlayRefusal::class,
            'refusal_told_at' => 'datetime',
            'synced_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }
}
