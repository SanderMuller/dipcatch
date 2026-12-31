<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\BillingGate;
use App\Billing\PlanComparison;
use App\Billing\ProPrice;
use App\Support\MoneyFormatter;

/**
 * Free and Pro side by side, with the way to Stripe's checkout, for
 * `<PlanComparison>`.
 */
final class PlanComparisonPresenter
{
    /**
     * `$offersTrial` is about this account: a former subscriber gets no
     * second free trial, so nothing may promise one.
     *
     * @return array<string, mixed>
     */
    public static function of(bool $offersTrial): array
    {
        $onSale = BillingGate::isOpen();

        return [
            'sections' => PlanComparison::sections(),
            'freePrice' => MoneyFormatter::symbol(ProPrice::currency()) . '0',
            'price' => ProPrice::label(),
            'yearlyPrice' => ProPrice::hasYearly() ? ProPrice::yearlyLabel() : null,
            'trialDays' => $onSale && $offersTrial ? ProPrice::trialDays() : null,
            'checkoutUrl' => $onSale ? route('billing.checkout') : null,
            'yearlyCheckoutUrl' => $onSale && ProPrice::hasYearly() ? route('billing.checkout', ['interval' => 'yearly']) : null,
        ];
    }
}
