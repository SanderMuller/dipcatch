<?php declare(strict_types=1);

namespace App\Actions\Billing;

use App\Billing\CheckoutSessions;
use App\Models\User;
use Throwable;

/**
 * Closes the Stripe checkout the person left open, before Pro starts another
 * way: they could still finish it, and have Pro twice.
 */
final readonly class EndStripeCheckout
{
    public function __construct(private CheckoutSessions $sessions) {}

    /**
     * True when the checkout is paid. Stripe writes no subscription here until
     * its webhook lands, so a paid checkout counts as one.
     */
    public function __invoke(User $user): bool
    {
        $sessionId = $user->stripe_checkout_session_id;
        $session = $sessionId === null ? null : $this->sessions->find($sessionId);

        if ($sessionId !== null && $session?->isOpen() === true) {
            try {
                $this->sessions->expire($sessionId);
            } catch (Throwable $exception) {
                report($exception);

                // Stripe also refuses this when the person has just paid.
                $session = $this->sessions->find($sessionId);
            }
        }

        return $session?->isPaid() === true;
    }
}
