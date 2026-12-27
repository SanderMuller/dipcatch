<?php declare(strict_types=1);

namespace App\Console\Commands;

use App\Billing\GooglePlay\PlayBillingGate;
use App\Jobs\HandlePlayPurchase;
use App\Models\PlaySubscription;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Catches what Google's notifications missed. Each purchase is asked for on
 * the queue, because production can stop a command halfway.
 */
#[Signature('dipcatch:sync-play-subscriptions {--all : Every purchase that has not ended, or ended in the last 30 days}')]
#[Description('Queue a check with Google Play for each subscription that may be out of date.')]
final class SyncPlaySubscriptionsCommand extends Command
{
    private const int ENDED_DAYS = 30;

    public function handle(): int
    {
        if (! PlayBillingGate::isConfigured()) {
            $this->info('Google Play billing is not configured.');

            return self::SUCCESS;
        }

        $queued = 0;
        $query = PlaySubscription::query()->select(['id', 'purchase_token']);

        foreach (($this->option('all') === true ? self::recent($query) : self::due($query))->lazyById() as $subscription) {
            dispatch(new HandlePlayPurchase($subscription->purchase_token));
            $queued++;
        }

        $this->reportDoubleBilling();
        $this->info("Queued {$queued} checks.");

        return self::SUCCESS;
    }

    /**
     * Not acknowledged yet, which Google undoes after three days, or past its
     * date without word of a renewal or an end.
     *
     * @param  EloquentQueryBuilder<PlaySubscription>  $query
     * @return EloquentQueryBuilder<PlaySubscription>
     */
    private static function due(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        return $query
            ->whereNotIn('state', PlaySubscription::ENDED_STATES)
            ->where(static fn (EloquentQueryBuilder $due): EloquentQueryBuilder => $due
                ->where(static fn (EloquentQueryBuilder $open): EloquentQueryBuilder => $open->whereNull('acknowledged_at')->whereNull('refused_reason')->whereNull('replaced_at'))
                ->orWhere('expires_at', '<=', now()));
    }

    /**
     * @param  EloquentQueryBuilder<PlaySubscription>  $query
     * @return EloquentQueryBuilder<PlaySubscription>
     */
    private static function recent(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        return $query->where(static fn (EloquentQueryBuilder $recent): EloquentQueryBuilder => $recent
            ->whereNotIn('state', PlaySubscription::ENDED_STATES)
            ->orWhere('expires_at', '>', now()->subDays(self::ENDED_DAYS)));
    }

    /** Every sale checks for this, so it should not happen. When it does, a person refunds one side. */
    private function reportDoubleBilling(): void
    {
        $payers = User::query()
            ->whereIn('id', PlaySubscription::query()->live()->select('user_id'))
            ->whereHas('subscriptions')
            ->with('subscriptions')
            ->lazyById();

        foreach ($payers as $user) {
            if ($user->payingSubscription()?->valid() === true && Cache::add("billing:play-and-stripe:{$user->id}", true, now()->addDay())) {
                report(new RuntimeException("Account {$user->id} pays for Pro at both Stripe and Google Play. Refund one of them."));
            }
        }
    }
}
