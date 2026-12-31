<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\BillingGate;
use App\Billing\BillingInterval;
use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimits;
use App\Billing\PlanSource;
use App\Billing\ProPrice;
use App\Models\PlaySubscription;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Config;

/**
 * The customer's own billing screen: the plan, how much of it they use, what
 * Pro adds, and the way to Stripe's portal. The private rules below decide
 * whether money is offered or refused.
 */
final readonly class BillingPresenter
{
    private function __construct(private User $user) {}

    /**
     * @return array<string, mixed>
     */
    public static function of(User $user): array
    {
        return new self($user)->page();
    }

    /**
     * @return array<string, mixed>
     */
    private function page(): array
    {
        $entitlements = $this->user->entitlements();
        $canUpgrade = $this->canUpgrade();
        $managedInPlay = $this->user->hasLivePlaySubscription();

        return [
            'isPro' => $this->user->isPro(),
            'status' => $this->status(),
            'notice' => $this->notice(),
            'usage' => [
                'products' => $this->products($entitlements),
                'shops' => $entitlements->maxShopsPerProduct(),
                'recheckHours' => $entitlements->recheckIntervalHours(),
                'historyDays' => $entitlements->historyKeptDays(),
            ],
            // Anyone Stripe knows about can reach the portal, whatever their
            // plan says. A lost chargeback drops the account to Free while
            // Stripe keeps billing the subscription: hiding the portal there
            // would leave someone paying with no way to stop.
            'portalUrl' => $this->user->stripe_id === null ? null : route('billing.portal'),
            'playUrl' => $managedInPlay ? self::playManageUrl() : null,
            'comparison' => $canUpgrade ? PlanComparisonPresenter::of($this->offersTrial()) : null,
            'notOnSale' => ! $this->user->isPro() && ! $canUpgrade && ! $this->isBlocked() && ! $managedInPlay,
            'aiHelp' => $this->aiHelp($entitlements),
        ];
    }

    /** The one line under the plan name: what it costs, or why it costs nothing now. */
    private function status(): string
    {
        $free = Entitlements::of(Plan::Free);

        return match ($this->user->planSource()) {
            PlanSource::Comp => __('Pro is on us, so there is nothing to pay'),
            PlanSource::Subscription => $this->stripeStatus(),
            PlanSource::PlaySubscription => $this->playStatus(),
            PlanSource::AccountTrial => __('Trial ends :date', ['date' => $this->date($this->user->trial_ends_at)]),
            PlanSource::Blocked, PlanSource::None => __('Free for :count products at up to :shops shops each', ['count' => $free->maxProducts(), 'shops' => $free->maxShopsPerProduct()]),
        };
    }

    /**
     * Only asked of an account that has Pro through this subscription. An
     * expired or never-paid row can sit in a grace period or carry a future
     * `trial_ends_at` too, and "Trial ends Friday" must not show under Free.
     */
    private function stripeStatus(): string
    {
        $subscription = $this->user->payingSubscription();
        $date = ['date' => $this->date($subscription->ends_at ?? $subscription?->trial_ends_at)];

        return match (true) {
            $subscription?->onTrial() === true => __('Trial ends :date', $date),
            $subscription?->onGracePeriod() === true => __('Cancelled. Pro runs until :date', $date),
            ProPrice::intervalOf($subscription?->stripe_price) === BillingInterval::Yearly => __(':price per year', ['price' => ProPrice::yearlyLabel()]),
            default => __(':price per month', ['price' => ProPrice::label()]),
        };
    }

    /** No price: Google sets what this customer pays. */
    private function playStatus(): string
    {
        $subscription = $this->user->currentPlaySubscription();
        $date = ['date' => $this->date($subscription?->expires_at)];

        return match (true) {
            $subscription?->state === PlaySubscription::STATE_IN_GRACE_PERIOD => __('Google Play could not take the payment'),
            $subscription?->auto_renewing === true => __('Pro through Google Play, renews on :date', $date),
            default => __('Pro through Google Play, ends on :date', $date),
        };
    }

    /**
     * What is wrong with the payment. The page has the words.
     *
     * @return list<'blocked'|'past-due'|'play-paused'|'play-failed'>
     */
    private function notice(): array
    {
        if ($this->isBlocked()) {
            return ['blocked'];
        }

        return array_values(array_filter([
            $this->user->isPastDue() ? 'past-due' : null,
            $this->user->isPro() || ! $this->user->hasLivePlaySubscription() ? null : $this->playNotice(),
        ]));
    }

    /**
     * @return 'play-paused'|'play-failed'
     */
    private function playNotice(): string
    {
        return $this->user->currentPlaySubscription()?->state === PlaySubscription::STATE_PAUSED ? 'play-paused' : 'play-failed';
    }

    /**
     * @return array{count: int, max: ?int, usedPercent: ?int, note: ?string}
     */
    private function products(Entitlements $entitlements): array
    {
        $count = $this->user->products()->count();
        $max = $entitlements->maxProducts();

        if ($max === null || $max === 0) {
            return ['count' => $count, 'max' => $max, 'usedPercent' => null, 'note' => null];
        }

        $remaining = app(PlanLimits::class)->remainingProducts($this->user) ?? 0;
        $full = $this->user->isPro() ? __('Full') : __('Full. Pro holds up to :max.', ['max' => Entitlements::of(Plan::Pro)->maxProducts()]);

        return [
            'count' => $count,
            'max' => $max,
            'usedPercent' => min(100, (int) round($count / $max * 100)),
            'note' => $remaining === 0 ? $full : trans_choice(':count place left|:count places left', $remaining),
        ];
    }

    /**
     * The opt-in AI features of a Pro plan, and which are on. Null where the
     * AI is not set up.
     *
     * @return list<array{label: string, hint: string, on: bool}>|null
     */
    private function aiHelp(Entitlements $entitlements): ?array
    {
        if (! $this->user->isPro() || ! TypeSafeClient::configured()) {
            return null;
        }

        return [
            ...($entitlements->allowsAutoCategories() ? [['label' => __('Automatic categories'), 'hint' => __('New products filed for you.'), 'on' => $this->user->auto_categories]] : []),
            ...($entitlements->allowsShopChecks() ? [['label' => __('Same-product check'), 'hint' => __('A warning when a new shop sells another flavour or pack.'), 'on' => $this->user->shop_checks]] : []),
        ];
    }

    /** The subscription's own page in Google Play, on a phone or on the web. */
    private static function playManageUrl(): string
    {
        return 'https://play.google.com/store/account/subscriptions?' . http_build_query([
            'sku' => Config::string('android.play_billing.product'),
            'package' => Config::string('android.package_name'),
        ]);
    }

    private function date(?CarbonInterface $date): ?string
    {
        return $date?->timezone($this->user->timezone ?: 'Europe/Amsterdam')->isoFormat('D MMMM YYYY');
    }

    private function isBlocked(): bool
    {
        return $this->user->billing_blocked_at !== null;
    }

    /**
     * A former subscriber gets no second free trial, so the button must not
     * promise one: checkout would create a paid subscription instead.
     */
    private function offersTrial(): bool
    {
        return ProPrice::trialDays() > 0 && $this->user->qualifiesForTrial();
    }

    private function canUpgrade(): bool
    {
        return ! $this->user->isPro() && BillingGate::isOpen() && ! $this->isBlocked() && ! $this->user->hasLivePlaySubscription();
    }
}
