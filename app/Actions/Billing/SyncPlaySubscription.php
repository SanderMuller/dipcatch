<?php declare(strict_types=1);

namespace App\Actions\Billing;

use App\Billing\GooglePlay\PlayDeveloperApi;
use App\Billing\GooglePlay\PlayPurchase;
use App\Models\PlaySubscription;
use App\Services\Google\GoogleApiFailed;

/**
 * Brings one stored purchase up to date with Google, and acknowledges it when
 * it is paid for and accepted.
 */
final readonly class SyncPlaySubscription
{
    public function __construct(private PlayDeveloperApi $api) {}

    /**
     * @param  PlayPurchase|null  $purchase  Google's answer, when the caller has just asked.
     *
     * @throws GoogleApiFailed
     */
    public function __invoke(PlaySubscription $subscription, ?PlayPurchase $purchase = null): PlaySubscription
    {
        $purchase ??= $this->api->subscription($subscription->purchase_token);

        if (! $purchase instanceof PlayPurchase) {
            return $this->forgottenByGoogle($subscription);
        }

        $subscription->forceFill([
            ...$purchase->columns(),
            'product_id' => $purchase->productId ?? $subscription->product_id,
            'acknowledged_at' => $purchase->acknowledged ? ($subscription->acknowledged_at ?? now()) : null,
            'synced_at' => now(),
        ])->save();

        if ($subscription->isEntitled()) {
            $this->endReplaced($subscription);

            if ($subscription->acknowledged_at === null) {
                $this->acknowledge($subscription);
            }
        }

        return $subscription;
    }

    /**
     * Google moves what was paid for the earlier purchase to this one, but can
     * still call the earlier one paid until its old end. It may belong to
     * another account, which would then have Pro on the same money.
     */
    private function endReplaced(PlaySubscription $subscription): void
    {
        if ($subscription->linked_purchase_token === null) {
            return;
        }

        PlaySubscription::query()
            ->where('purchase_token', $subscription->linked_purchase_token)
            ->whereNull('replaced_at')
            ->update(['replaced_at' => now()]);
    }

    /** A failure takes nothing from the person, who has paid. The hourly run tries again. */
    private function acknowledge(PlaySubscription $subscription): void
    {
        try {
            $this->api->acknowledge($subscription->product_id, $subscription->purchase_token);
        } catch (GoogleApiFailed $exception) {
            report($exception);

            return;
        }

        $subscription->forceFill(['acknowledged_at' => now()])->save();
    }

    /** Google drops a purchase 60 days after its end. Before that end, its answer is a fault and ends nothing. */
    private function forgottenByGoogle(PlaySubscription $subscription): PlaySubscription
    {
        if ($subscription->expires_at?->isFuture() === true) {
            throw new GoogleApiFailed("Google Play has no purchase for play subscription {$subscription->id}, which runs until {$subscription->expires_at->toDateString()}.");
        }

        $subscription->forceFill(['state' => PlaySubscription::STATE_EXPIRED, 'auto_renewing' => false, 'synced_at' => now()])->save();

        return $subscription;
    }
}
