<?php declare(strict_types=1);

namespace App\Actions\Billing;

use App\Billing\GooglePlay\PlayBillingGate;
use App\Billing\GooglePlay\PlayBillingLock;
use App\Billing\ProPrice;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;

/**
 * The free trial the app offers: on the account itself, without a card and
 * without Google. One per account, shared with the trial Stripe gives.
 */
final readonly class StartAccountTrial
{
    public function __construct(private EndStripeCheckout $endStripeCheckout) {}

    /**
     * False when this account cannot have the trial.
     *
     * @throws LockTimeoutException
     */
    public function __invoke(User $user): bool
    {
        return PlayBillingLock::hold($user->id, function () use ($user): bool {
            // The checkout may hold Stripe's own trial.
            if (! self::isOfferedTo($user->refresh()) || ($this->endStripeCheckout)($user)) {
                return false;
            }

            return $user->forceFill([
                'trial_ends_at' => now()->addDays(ProPrice::trialDays()),
                'trial_used_at' => now(),
            ])->save();
        });
    }

    public static function isOfferedTo(User $user): bool
    {
        return ProPrice::trialDays() > 0
            && PlayBillingGate::isOpenFor($user)
            && $user->billing_blocked_at === null
            && ! $user->isPro()
            && $user->qualifiesForTrial();
    }
}
