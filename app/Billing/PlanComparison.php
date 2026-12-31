<?php declare(strict_types=1);

namespace App\Billing;

/**
 * Free and Pro side by side, row by row, with what Pro adds on each row: for
 * the pricing page and for the plan pages in the app. The numbers come from
 * the plans, never typed, so no page can drift from what a plan gives.
 *
 * @phpstan-type Row array{label: string, hint: string, free: string|bool, pro: string|bool, gain: ?string}
 */
final class PlanComparison
{
    /**
     * A cell that is `true` is a tick, `false` a dash.
     *
     * @return list<array{title: string, rows: list<Row>}>
     */
    public static function sections(): array
    {
        $free = Entitlements::of(Plan::Free);
        $pro = Entitlements::of(Plan::Pro);

        return [
            ['title' => __('Tracking'), 'rows' => self::tracking($free, $pro)],
            ['title' => __('Alerts'), 'rows' => [
                self::both(__('Price drop alerts'), __('Email, in-app and browser push.')),
                self::row(__('Alerts per hour'), __('For the days everything is on offer.'), (string) $free->notificationsHourlyLimit(), (string) $pro->notificationsHourlyLimit(), __(':times× more', ['times' => self::times($pro->notificationsHourlyLimit(), $free->notificationsHourlyLimit())])),
                self::both(__('Target price per kilo'), __('Any shop, any pack, at the price you set.')),
            ]],
            ['title' => __('History'), 'rows' => [
                self::row(__('Price history'), __('Tells a real low from the usual offer.'), __(':days days', ['days' => $free->historyKeptDays()]), __(':days days', ['days' => $pro->historyKeptDays()]), __(':times× longer', ['times' => self::times($pro->historyKeptDays(), $free->historyKeptDays())])),
                self::proOnly(__('Price changes list'), __('Every change of the lowest price, and what DipCatch did about it.')),
                self::proOnly(__('Public links'), __('Share a product page with its prices and shops.')),
            ]],
            ['title' => __('AI help, off until you switch it on'), 'rows' => [
                self::proOnly(__('More shops found'), __('A web search, by name and by barcode, for other shops that sell it. AI checks each one first.')),
                self::proOnly(__('Same-product check'), __('A warning when a new shop sells another flavour or pack.')),
                self::proOnly(__('Pack-size check'), __('A shop that hides its pack size is checked, so the price per kilo stays right.')),
                self::proOnly(__('Alert price from past offers'), __('A suggested alert price, from how deep this product usually goes on sale.')),
                self::proOnly(__('Automatic categories'), __('New products filed for you.')),
            ]],
        ];
    }

    /**
     * @return list<Row>
     */
    private static function tracking(Entitlements $free, Entitlements $pro): array
    {
        return [
            self::row(__('Products'), __('Everything you buy again and again.'), (string) $free->maxProducts(), (string) $pro->maxProducts(), __(':times× more', ['times' => self::times((int) $pro->maxProducts(), (int) $free->maxProducts())])),
            self::row(__('Shops per product'), __('The best buy is only as good as the shops you compare.'), (string) $free->maxShopsPerProduct(), __('Unlimited'), __('No limit')),
            self::row(__('Price checks'), __('How soon a new price reaches you.'), __('Every :hours h', ['hours' => $free->recheckIntervalHours()]), __('Every :hours h', ['hours' => $pro->recheckIntervalHours()]), __(':times× as often', ['times' => (int) round($free->recheckIntervalHours() / max(1, $pro->recheckIntervalHours()))])),
            self::both(__('Price per kilo, litre or piece'), __('Packs of different sizes compared fairly.')),
        ];
    }

    private static function times(int $pro, int $free): int
    {
        return (int) floor($pro / max(1, $free));
    }

    /**
     * @return Row
     */
    private static function both(string $label, string $hint): array
    {
        return self::row($label, $hint, free: true, pro: true);
    }

    /**
     * @return Row
     */
    private static function proOnly(string $label, string $hint): array
    {
        return self::row($label, $hint, free: false, pro: true, gain: __('Pro only'));
    }

    /**
     * @return Row
     */
    private static function row(string $label, string $hint, string|bool $free, string|bool $pro, ?string $gain = null): array
    {
        return ['label' => $label, 'hint' => $hint, 'free' => $free, 'pro' => $pro, 'gain' => $gain];
    }
}
