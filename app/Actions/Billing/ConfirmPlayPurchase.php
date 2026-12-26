<?php declare(strict_types=1);

namespace App\Actions\Billing;

use App\Billing\CheckoutSessions;
use App\Billing\GooglePlay\PlayBillingLock;
use App\Billing\GooglePlay\PlayConfirmation;
use App\Billing\GooglePlay\PlayDeveloperApi;
use App\Billing\GooglePlay\PlayPurchase;
use App\Billing\GooglePlay\PlayPurchaseOwner;
use App\Billing\GooglePlay\PlayRefusal;
use App\Enums\ExtensionErrorCode;
use App\Models\PlaySubscription;
use App\Models\User;
use App\Services\Google\GoogleApiFailed;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Config;
use SensitiveParameter;
use Throwable;

/**
 * Ties a Google Play purchase to an account and turns Pro on, or decides that
 * the account may not have it. A purchase nobody acknowledges is refunded by
 * Google, which is how a second subscription is undone.
 */
final readonly class ConfirmPlayPurchase
{
    public function __construct(
        private PlayDeveloperApi $api,
        private SyncPlaySubscription $sync,
        private CheckoutSessions $checkoutSessions,
    ) {}

    /**
     * @param  bool  $recovery  The call does not follow a purchase the person just made.
     *
     * @throws GoogleApiFailed|LockTimeoutException
     */
    public function __invoke(User $user, #[SensitiveParameter] string $token, bool $recovery = false): PlayConfirmation
    {
        $confirmation = PlayBillingLock::hold($user->id, function () use ($user, $token): PlayConfirmation {
            $confirmation = $this->confirm($user, $token);

            if ($confirmation->isRefused()) {
                PlaySubscription::query()
                    ->whereBelongsTo($user)
                    ->where('purchase_token', $token)
                    ->whereNull('refusal_told_at')
                    ->update(['refusal_told_at' => now()]);
            }

            return $confirmation;
        });

        return $recovery ? $confirmation->withoutOldNews() : $confirmation;
    }

    /**
     * The same for a purchase only Google told us about. Nobody reads the
     * outcome, so a refusal stays news for the app.
     *
     * @throws LockTimeoutException
     */
    public function adopt(User $owner, #[SensitiveParameter] string $token): void
    {
        PlayBillingLock::hold($owner->id, fn (): PlayConfirmation => $this->confirm($owner, $token));
    }

    /**
     * Brings a stored purchase up to date.
     *
     * @throws LockTimeoutException
     */
    public function refresh(PlaySubscription $subscription): void
    {
        PlayBillingLock::hold($subscription->user_id, fn (): PlaySubscription => $this->synced($subscription->refresh()));
    }

    private function confirm(User $user, #[SensitiveParameter] string $token): PlayConfirmation
    {
        $known = PlaySubscription::query()->firstWhere('purchase_token', $token);

        if ($known instanceof PlaySubscription) {
            return $this->confirmKnown($user, $known);
        }

        $purchase = $this->api->subscription($token);

        if (! $purchase instanceof PlayPurchase || $purchase->productId !== Config::string('android.play_billing.product')) {
            return PlayConfirmation::refused(ExtensionErrorCode::PurchaseRefused->message());
        }

        if ($purchase->accountId !== null && $purchase->accountId !== $user->play_account_id) {
            return self::belongsToAnother();
        }

        if (PlayPurchaseOwner::of($purchase)?->isNot($user) === true) {
            return self::belongsToAnother();
        }

        $subscription = PlaySubscription::query()->createOrFirst(['purchase_token' => $token], [
            ...$purchase->columns(),
            'user_id' => $user->id,
            'product_id' => $purchase->productId,
            'refused_reason' => $this->refusal($user, $purchase),
            'synced_at' => now(),
        ]);

        // Another account sent the same purchase in at the same moment.
        if (! $subscription->wasRecentlyCreated) {
            return $this->confirmKnown($user, $subscription);
        }

        return $subscription->refused_reason === null
            ? self::outcome(($this->sync)($subscription, $purchase), wasPro: false)
            : self::refusedFor($subscription, $subscription->refused_reason);
    }

    private function confirmKnown(User $user, PlaySubscription $subscription): PlayConfirmation
    {
        if ($subscription->user_id !== $user->id) {
            return self::belongsToAnother();
        }

        if ($subscription->refused_reason !== null) {
            return self::refusedFor($subscription, $subscription->refused_reason);
        }

        $wasPro = $subscription->isEntitled();

        // The app sends its purchases in at every start. A payment that was
        // still open is the one thing a person waits for.
        if ($subscription->state === PlaySubscription::STATE_PENDING || $subscription->synced_at->isBefore(now()->subHour())) {
            $subscription = $this->synced($subscription);
        }

        return $subscription->refused_reason === null
            ? self::outcome($subscription, $wasPro)
            : self::refusedFor($subscription, $subscription->refused_reason);
    }

    /** A purchase that was pending when it came in is judged here, once it is paid. */
    private function synced(PlaySubscription $subscription): PlaySubscription
    {
        $purchase = $subscription->state === PlaySubscription::STATE_PENDING ? $this->api->subscription($subscription->purchase_token) : null;

        if ($purchase instanceof PlayPurchase && $purchase->state !== PlaySubscription::STATE_PENDING) {
            $subscription->refused_reason ??= $this->refusal($subscription->user, $purchase);
        }

        return ($this->sync)($subscription, $purchase);
    }

    private static function outcome(PlaySubscription $subscription, bool $wasPro): PlayConfirmation
    {
        return match (true) {
            $subscription->isEntitled() => PlayConfirmation::pro(isNews: ! $wasPro),
            $subscription->state === PlaySubscription::STATE_PENDING => PlayConfirmation::pending(),
            default => PlayConfirmation::none(),
        };
    }

    private static function refusedFor(PlaySubscription $subscription, PlayRefusal $reason): PlayConfirmation
    {
        return PlayConfirmation::refused($reason->message(), isNews: $subscription->refusal_told_at === null);
    }

    private static function belongsToAnother(): PlayConfirmation
    {
        return PlayConfirmation::refused(__('This Google Play subscription belongs to another DipCatch account.'));
    }

    /** Why this account may not have the purchase, or null when it may. */
    private function refusal(User $user, PlayPurchase $purchase): ?PlayRefusal
    {
        return match (true) {
            // Nothing left to refuse, and no refund to announce.
            in_array($purchase->state, PlaySubscription::ENDED_STATES, strict: true) => null,
            // Not paid yet. Decided when it is, on how the account stands then.
            $purchase->state === PlaySubscription::STATE_PENDING => null,
            $user->billing_blocked_at !== null => PlayRefusal::Blocked,
            $user->isComped() => PlayRefusal::Comped,
            $user->payingSubscription()?->valid() === true, $this->paidAtStripe($user) => PlayRefusal::StripeActive,
            $this->hasAnotherLiveOne($user, $purchase) => PlayRefusal::PlayActive,
            default => null,
        };
    }

    /**
     * A Checkout session the person left open could still be paid, and then
     * they would pay twice. Stripe writes no subscription here until its
     * webhook lands, so a paid session counts as one.
     */
    private function paidAtStripe(User $user): bool
    {
        $sessionId = $user->stripe_checkout_session_id;
        $session = $sessionId === null ? null : $this->checkoutSessions->find($sessionId);

        if ($sessionId !== null && $session?->isOpen() === true) {
            try {
                $this->checkoutSessions->expire($sessionId);
            } catch (Throwable $exception) {
                report($exception);

                // Stripe also refuses this when the person has just paid.
                $session = $this->checkoutSessions->find($sessionId);
            }
        }

        return $session?->isPaid() === true;
    }

    /** Possible with two Google accounts on one phone. */
    private function hasAnotherLiveOne(User $user, PlayPurchase $purchase): bool
    {
        // Asked again first, and not only the ones that look live: a row can
        // have missed an end as well as a renewal.
        return PlaySubscription::query()
            ->whereBelongsTo($user)
            ->whereNull('refused_reason')
            ->whereNotIn('state', [...PlaySubscription::ENDED_STATES, PlaySubscription::STATE_PENDING])
            ->get()
            ->reject(static fn (PlaySubscription $other): bool => $other->purchase_token === $purchase->linkedPurchaseToken)
            ->contains(fn (PlaySubscription $other): bool => ($this->sync)($other)->isLive());
    }
}
