<?php declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Billing\ConfirmPlayPurchase;
use App\Billing\GooglePlay\PlayDeveloperApi;
use App\Billing\GooglePlay\PlayPurchase;
use App\Billing\GooglePlay\PlayPurchaseOwner;
use App\Models\PlaySubscription;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use SensitiveParameter;

/**
 * Asks Google how a purchase stands, after a notification about it or for the
 * hourly check. A purchase nobody has sent in yet is given to its account:
 * somebody who paid and never came back to the app, or who subscribed again in
 * Google Play itself.
 */
#[Tries(5)]
#[Backoff([60, 300, 900, 900])]
#[Timeout(90)]
final class HandlePlayPurchase implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[SensitiveParameter] public string $purchaseToken) {}

    public function handle(PlayDeveloperApi $api, ConfirmPlayPurchase $confirm): void
    {
        $subscription = PlaySubscription::query()->firstWhere('purchase_token', $this->purchaseToken);

        if ($subscription instanceof PlaySubscription) {
            $confirm->refresh($subscription);

            return;
        }

        $purchase = $api->subscription($this->purchaseToken);
        $owner = $purchase instanceof PlayPurchase ? PlayPurchaseOwner::of($purchase) : null;

        if ($owner instanceof User) {
            $confirm($owner, $this->purchaseToken, recovery: true);
        }
    }
}
