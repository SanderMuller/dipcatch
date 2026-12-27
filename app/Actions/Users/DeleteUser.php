<?php declare(strict_types=1);

namespace App\Actions\Users;

use App\Actions\Billing\SyncPlaySubscription;
use App\Billing\CheckoutSessions;
use App\Billing\GooglePlay\PlayBillingLock;
use App\Billing\GooglePlay\PlayDeveloperApi;
use App\Billing\StripeCustomers;
use App\Models\PlaySubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Removes an account and everything that hangs off it.
 *
 * Products, price drop events, imports and exports go with the row through
 * their cascading foreign keys. The tables Cashier, Passport and web push
 * own have no such key, so they are cleared here. Payment and dispute rows
 * keep their history and only lose the user reference.
 */
final readonly class DeleteUser
{
    public function __construct(
        private CheckoutSessions $sessions,
        private StripeCustomers $customers,
        private RevokeCredentials $revokeCredentials,
        private SyncPlaySubscription $syncPlaySubscription,
        private PlayDeveloperApi $googlePlay,
    ) {}

    public function __invoke(User $user, User $actor): void
    {
        // Until the row is gone: a purchase confirmed in between would keep renewing.
        $deleted = PlayBillingLock::hold($user->id, function () use ($user): bool {
            try {
                // A checkout can have made a Stripe customer while this waited for the lock.
                $user->refresh();
            } catch (ModelNotFoundException) {
                // The same request, sent twice.
                return false;
            }

            $this->stopGooglePlay($user);
            $this->stopStripe($user);
            $this->remove($user);

            return true;
        });

        // The row is gone, so the remember token is too. Without this a
        // later logout on the same instance cycles the token and saves the
        // model, which re-inserts the account Laravel just deleted.
        $user->setRememberToken('');

        if (! $deleted) {
            return;
        }

        // A delete leaves no row behind to read afterwards, so the email is
        // logged with the id.
        Log::info('User deleted', [
            'user_id' => $user->getKey(),
            'email' => $user->email,
            'by' => $actor->getKey(),
        ]);
    }

    private function remove(User $user): void
    {
        DB::transaction(function () use ($user): void {
            DB::table('subscription_items')
                ->whereIn('subscription_id', $user->subscriptions()->pluck('id'))
                ->delete();

            $user->subscriptions()->delete();

            ($this->revokeCredentials)($user);

            $user->notifications()->delete();
            $user->pushSubscriptions()->delete();

            $user->delete();
        });
    }

    /**
     * Ends the renewals; the paid period is not refunded. For the same reason
     * as at Stripe, a failure stops the delete.
     *
     * Google is asked first how each one stands. One that ended or no longer
     * renews needs no cancel, and an error on it would keep the account.
     * A purchase that is pending or refused needs nothing, because Google
     * refunds what nobody acknowledges.
     */
    private function stopGooglePlay(User $user): void
    {
        $subscriptions = $user->playSubscriptions()
            ->whereNull('refused_reason')
            ->whereNotIn('state', [...PlaySubscription::ENDED_STATES, PlaySubscription::STATE_PENDING])
            ->get();

        foreach ($subscriptions as $subscription) {
            $current = ($this->syncPlaySubscription)($subscription);

            if ($current->isLive() && $current->auto_renewing) {
                $this->googlePlay->cancel($current->purchase_token);
            }
        }
    }

    /**
     * Everything Stripe could still charge this card for, and on purpose
     * before the database work: an account that is gone while Stripe keeps
     * billing is worse than a delete that did not happen.
     *
     * Deleting the customer cancels its subscriptions, including one whose
     * webhook has not landed yet — so the local rows are never the source
     * of truth here. The open Checkout session goes first, because a
     * session that completes after the customer is gone is the same charge
     * by another route.
     */
    private function stopStripe(User $user): void
    {
        if ($user->stripe_id === null) {
            return;
        }

        $sessionId = $user->stripe_checkout_session_id;

        if (is_string($sessionId) && $this->sessions->find($sessionId)?->isOpen() === true) {
            $this->sessions->expire($sessionId);
        }

        $this->customers->delete($user->stripe_id);
    }
}
