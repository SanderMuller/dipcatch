<?php declare(strict_types=1);

namespace App\Http\Mobile;

use App\Actions\Billing\StartAccountTrial;
use App\Billing\Entitlements;
use App\Billing\GooglePlay\PlayAccountId;
use App\Billing\GooglePlay\PlayBillingGate;
use App\Billing\Plan;
use App\Billing\PlanSource;
use App\Billing\ProPrice;
use App\Models\PlaySubscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Config;

/**
 * What the app may sell, and how the account has Pro now. It never holds a
 * price: the app shows Google's.
 */
final class MobileBilling
{
    /**
     * @return array<string, mixed>
     */
    public static function of(User $user): array
    {
        $isOpen = PlayBillingGate::isOpenFor($user);

        return [
            'can_buy' => $isOpen && $user->billing_blocked_at === null && ! $user->isPro() && ! $user->hasRunningSubscription(),
            'product' => $isOpen ? Config::string('android.play_billing.product') : null,
            'base_plans' => $isOpen ? Config::array('android.play_billing.base_plans') : null,
            'play_account_id' => $isOpen ? PlayAccountId::for($user) : $user->play_account_id,
            'trial_days' => StartAccountTrial::isOfferedTo($user) ? ProPrice::trialDays() : null,
            // Whatever the status says: nobody Google charges may lose the way to cancel.
            'manage_in_play' => $user->hasLivePlaySubscription(),
            'pro' => self::pro(),
            'status' => self::status($user),
        ];
    }

    /**
     * @return array{products_max: ?int, check_hours: int, history_days: int}
     */
    private static function pro(): array
    {
        $pro = Entitlements::of(Plan::Pro);

        return [
            'products_max' => $pro->maxProducts(),
            'check_hours' => $pro->recheckIntervalHours(),
            'history_days' => $pro->historyKeptDays(),
        ];
    }

    /**
     * `date` is when it renews or ends, by `renews`. Null when there is none to tell.
     *
     * @return array{kind: string, date: ?string, renews: bool}
     */
    private static function status(User $user): array
    {
        $source = $user->planSource();
        $play = $user->currentPlaySubscription();

        return match (true) {
            $source === PlanSource::Blocked => self::kind('blocked'),
            $source === PlanSource::Comp => self::kind('comped'),
            $user->payingSubscription()?->valid() === true => self::kind('website'),
            $play instanceof PlaySubscription => self::kind(match ($play->state) {
                PlaySubscription::STATE_IN_GRACE_PERIOD => 'play_grace',
                PlaySubscription::STATE_ON_HOLD => 'play_on_hold',
                PlaySubscription::STATE_PAUSED => 'play_paused',
                default => 'play',
            }, $play->isEntitled() ? $play->expires_at : null, $play->isEntitled() && $play->auto_renewing),
            $source === PlanSource::AccountTrial => self::kind('account_trial', $user->trial_ends_at),
            default => self::kind('free'),
        };
    }

    /**
     * @return array{kind: string, date: ?string, renews: bool}
     */
    private static function kind(string $kind, ?CarbonInterface $date = null, bool $renews = false): array
    {
        return ['kind' => $kind, 'date' => $date?->toIso8601ZuluString(), 'renews' => $renews];
    }
}
