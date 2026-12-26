<?php declare(strict_types=1);

namespace App\Livewire\Billing;

use App\Billing\BillingGate;
use App\Billing\BillingInterval;
use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimits;
use App\Billing\PlanSource;
use App\Billing\ProPrice;
use App\Models\PlaySubscription;
use App\Models\Product;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Config;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The customer's own billing screen: the plan, how much of it they use, what
 * Pro adds, and the way to Stripe's portal. The private rules below decide
 * whether money is offered or refused.
 */
final class BillingPage extends Component
{
    public const int MAX_CHECKOUT_POLLS = 15;

    /** `done` when Stripe's checkout sent the customer back here. */
    #[Url]
    public string $checkout = '';

    #[Locked]
    public int $checkoutWaits = 0;

    /**
     * Stripe can send the customer back before its webhook makes the account
     * Pro. Until then the page polls here; once Pro, it tells the Pro dialog.
     */
    public function waitForPro(): void
    {
        if ($this->user()->isPro()) {
            $this->dispatch('pro-started');

            return;
        }

        $this->checkoutWaits++;
    }

    /** The Pro dialog switched a feature on: the "AI help in your plan" badges follow. */
    #[On('ai-feature-switched-on')]
    public function aiFeatureSwitchedOn(): void {}

    public function render(): View
    {
        return view('livewire.billing.billing-page', [
            'plan' => $this->user()->plan(),
            'entitlements' => $this->entitlements(),
            'pro' => Entitlements::of(Plan::Pro),
            'productCount' => $this->productCount(),
            'remainingProducts' => app(PlanLimits::class)->remainingProducts($this->user()),
            'status' => $this->status(),
            'isBlocked' => $this->isBlocked(),
            'priceLabel' => ProPrice::label(),
            'yearlyLabel' => ProPrice::hasYearly() ? ProPrice::yearlyLabel() : null,
            'trialDays' => ProPrice::trialDays(),
            'offersTrial' => $this->offersTrial(),
            'canUpgrade' => $this->canUpgrade(),
            'canManageBilling' => $this->canManageBilling(),
            'isPastDue' => $this->user()->isPastDue(),
            'isPro' => $this->user()->isPro(),
            'playManageUrl' => $this->user()->hasLivePlaySubscription() ? self::playManageUrl() : null,
            'playState' => $this->user()->currentPlaySubscription()?->state,
            'autoCategoriesOn' => $this->user()->auto_categories,
            'shopChecksOn' => $this->user()->shop_checks,
            'aiAvailable' => TypeSafeClient::configured(),
            'checkoutDone' => $this->checkout === 'done',
            'stillWaiting' => $this->checkoutWaits < self::MAX_CHECKOUT_POLLS,
        ]);
    }

    /** The one line under the plan name: what it costs, or why it costs nothing now. */
    private function status(): string
    {
        $free = Entitlements::of(Plan::Free);

        return match ($this->user()->planSource()) {
            PlanSource::Comp => __('Pro is on us, so there is nothing to pay'),
            PlanSource::Subscription => $this->stripeStatus(),
            PlanSource::PlaySubscription => $this->playStatus(),
            PlanSource::AccountTrial => __('Trial ends :date', ['date' => $this->date($this->user()->trial_ends_at)]),
            PlanSource::Blocked, PlanSource::None => __('Free for :count products at up to :shops shops each', ['count' => $free->maxProducts(), 'shops' => $free->maxShopsPerProduct()]),
        };
    }

    private function stripeStatus(): string
    {
        return match (true) {
            $this->isOnTrial() => __('Trial ends :date', ['date' => $this->periodEndsAt()]),
            $this->isCancelling() => __('Cancelled. Pro runs until :date', ['date' => $this->periodEndsAt()]),
            ProPrice::intervalOf($this->user()->payingSubscription()?->stripe_price) === BillingInterval::Yearly => __(':price per year', ['price' => ProPrice::yearlyLabel()]),
            default => __(':price per month', ['price' => ProPrice::label()]),
        };
    }

    /** No price: Google sets what this customer pays. */
    private function playStatus(): string
    {
        $subscription = $this->user()->currentPlaySubscription();
        $date = ['date' => $this->date($subscription?->expires_at)];

        return match (true) {
            $subscription?->state === PlaySubscription::STATE_IN_GRACE_PERIOD => __('Google Play could not take the payment'),
            $subscription?->auto_renewing === true => __('Pro through Google Play, renews on :date', $date),
            default => __('Pro through Google Play, ends on :date', $date),
        };
    }

    /** The subscription's own page in Google Play, on a phone or on the web. */
    private static function playManageUrl(): string
    {
        return 'https://play.google.com/store/account/subscriptions?' . http_build_query([
            'sku' => Config::string('android.play_billing.product'),
            'package' => Config::string('android.package_name'),
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function entitlements(): Entitlements
    {
        return $this->user()->entitlements();
    }

    private function productCount(): int
    {
        return Product::query()->where('user_id', $this->user()->id)->count();
    }

    /**
     * The renewal or expiry date to show. Null when there is nothing dated to
     * say — a free account with no history.
     */
    private function periodEndsAt(): ?string
    {
        $subscription = $this->user()->payingSubscription();

        if ($subscription === null) {
            return null;
        }

        return $this->date($subscription->ends_at ?? $subscription->trial_ends_at);
    }

    private function date(?CarbonInterface $date): ?string
    {
        return $date?->timezone($this->user()->timezone ?: 'Europe/Amsterdam')->isoFormat('D MMMM YYYY');
    }

    /**
     * Both of these explain why the account has Pro, so both are gated on
     * having it. A subscription can sit in a grace period or carry a future
     * `trial_ends_at` while `plan()` says Free — an expired or never-paid row
     * does both — and the card would then print "Trial ends Friday" under the
     * Free plan name.
     */
    private function isCancelling(): bool
    {
        return $this->user()->isPro()
            && $this->user()->payingSubscription()?->onGracePeriod() === true;
    }

    private function isOnTrial(): bool
    {
        return $this->user()->isPro()
            && $this->user()->payingSubscription()?->onTrial() === true;
    }

    private function isBlocked(): bool
    {
        return $this->user()->billing_blocked_at !== null;
    }

    /**
     * A former subscriber gets no second free fortnight, so the button must not
     * promise one — checkout would create a paid subscription instead.
     */
    private function offersTrial(): bool
    {
        return ProPrice::trialDays() > 0 && $this->user()->qualifiesForTrial();
    }

    private function canUpgrade(): bool
    {
        return BillingGate::isOpen() && ! $this->isBlocked() && ! $this->user()->hasLivePlaySubscription();
    }

    /**
     * Anyone Stripe knows about can reach the portal, whatever their plan says.
     * A lost chargeback drops the account to Free while Stripe keeps billing the
     * subscription — hiding the portal there would leave someone paying with no
     * way to stop.
     */
    private function canManageBilling(): bool
    {
        return $this->user()->stripe_id !== null;
    }
}
