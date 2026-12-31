<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\HistoryWindow;
use App\Billing\ProPitch;
use App\Charts\ChartScale;
use App\Charts\PriceChangeAction;
use App\Charts\PriceChangeLog;
use App\Charts\PriceHistorySeries;
use App\Charts\UnitLineCoverage;
use App\Models\Product;
use App\Models\User;
use App\Support\MoneyFormatter;
use App\Support\UnitWord;
use Carbon\CarbonInterface;

/**
 * The price chart of a product and the list of changes under it. The range
 * comes from the client; the plan clamps it in {@see HistoryWindow::start()},
 * whatever the menu offered.
 *
 * @phpstan-import-type PriceChange from PriceChangeLog
 */
final class PriceHistoryPresenter
{
    public const string DEFAULT_RANGE = '90';

    private const array SHORT_LABELS = ['30' => '1M', '90' => '3M', '365' => '1Y', HistoryWindow::ALL => 'All'];

    /**
     * @return array<string, mixed>
     */
    public static function of(Product $product, User $user, string $range): array
    {
        $chart = new PriceHistorySeries($product, $range)->chart();
        $perUnit = UnitWord::forCode($chart['unit']);
        $hasUnitNow = is_float(array_last($chart['rows'])['unit'] ?? null);

        return [
            'range' => $range,
            'ranges' => self::ranges($user),
            'notice' => self::notice($product, $user),
            'currency' => $chart['currency'],
            'perUnit' => $perUnit,
            // A current price with no pack size has no point on the per-unit
            // line, and a line that only began at the last check is one dot on
            // an empty chart. Both open on the pack price.
            'basis' => $perUnit !== null && $hasUnitNow && $chart['unitCoverage'] >= UnitLineCoverage::READABLE ? 'unit' : 'price',
            'hasNotified' => $chart['hasNotified'],
            'rows' => $chart['rows'],
            'lines' => [
                'price' => self::line($chart, 'price', 2),
                'unit' => $perUnit === null ? null : self::line($chart, 'unit', $chart['unitDecimals'], $perUnit),
            ],
            'changes' => match (true) {
                $user->entitlements()->allowsPriceChanges() => 'list',
                ProPitch::for($user)?->canBuy === true => 'offer',
                default => null,
            },
        ];
    }

    /**
     * What one line needs beside its points: the ticks of its axis and the two
     * labels on it.
     *
     * @param  array{rows: list<array<string, mixed>>, currency: string, latest: array{price: ?array{value: float, dropToday: ?int}, unit: ?array{value: float, dropToday: ?int}}, ...}  $chart
     * @param  'price'|'unit'  $field
     * @return array{decimals: int, ticks: list<float>, now: ?array{text: string, dropToday: ?int}, notified: ?string}
     */
    private static function line(array $chart, string $field, int $decimals, ?string $perUnit = null): array
    {
        $latest = $chart['latest'][$field];
        $marker = $field === 'unit' ? 'notifiedUnit' : 'notified';
        $lastAlert = array_last(array_filter($chart['rows'], static fn (array $row): bool => isset($row[$marker])))['notified'] ?? null;

        return [
            'decimals' => $decimals,
            'ticks' => ChartScale::ticks(array_values(array_filter(array_column($chart['rows'], $field), is_float(...))), $decimals),
            'now' => $latest === null ? null : [
                'text' => $perUnit === null
                    ? MoneyFormatter::format((string) $latest['value'], $chart['currency'])
                    : MoneyFormatter::unitPrice((string) $latest['value'], $chart['currency']) . ' ' . $perUnit,
                'dropToday' => $latest['dropToday'],
            ],
            // The price the alert stated, on either line: the per-unit point only marks when it fired.
            'notified' => is_float($lastAlert) ? MoneyFormatter::format((string) $lastAlert, $chart['currency']) : null,
        ];
    }

    /**
     * @return list<array{value: string, label: string, short: string}>
     */
    private static function ranges(User $user): array
    {
        $ranges = [];

        foreach (HistoryWindow::filters($user->entitlements()->historyDays()) as $value => $label) {
            $ranges[] = ['value' => (string) $value, 'label' => $label, 'short' => self::SHORT_LABELS[$value]];
        }

        return $ranges;
    }

    /**
     * Says why the long ranges are missing, only when this product has price
     * history older than the plan shows: on a newer product the limit hides
     * nothing yet.
     */
    private static function notice(Product $product, User $user): ?string
    {
        $maxDays = $user->entitlements()->historyDays();

        if ($maxDays === null) {
            return null;
        }

        $oldest = $product->cheapestHistory()->inOrder()->first()?->started_at;

        if ($oldest === null || $oldest->isAfter(now()->subDays($maxDays))) {
            return null;
        }

        return __('This product has :age of price history. Your plan shows the last :days days, Pro shows all of it.', [
            'age' => $oldest->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE, parts: 1),
            'days' => $maxDays,
        ]);
    }

    /**
     * The changes in the range, newest first, each with what DipCatch did
     * about it.
     *
     * @return array{rows: list<array<string, mixed>>, hasMore: bool}
     */
    public static function changes(Product $product, User $user, string $range, int $limit): array
    {
        $rows = new PriceChangeLog($product, HistoryWindow::start($user->entitlements()->historyDays(), $range))->rows();
        $timezone = $user->timezone === '' ? 'Europe/Amsterdam' : $user->timezone;

        return [
            'rows' => array_map(static fn (array $row): array => self::change($row, (string) $product->currency, $timezone), array_slice($rows, 0, $limit)),
            'hasMore' => count($rows) > $limit,
        ];
    }

    /**
     * @param  PriceChange  $row
     * @return array<string, mixed>
     */
    private static function change(array $row, string $currency, string $timezone): array
    {
        // Per kilo, litre or piece once the product compares in a unit, as its alerts do.
        $money = static fn (string $amount): string => $row['unit'] === null
            ? MoneyFormatter::format($amount, $currency)
            : MoneyFormatter::unitPrice($amount, $currency) . ' ' . UnitWord::forCode($row['unit']);
        $action = $row['action'];

        return [
            'at' => $row['at']->toIso8601String(),
            'when' => $row['at']->setTimezone($timezone)->isoFormat('D MMM, HH:mm'),
            'from' => $row['from'] === null ? null : $money($row['from']),
            'to' => $row['to'] === null ? __('No price') : $money($row['to']),
            'percent' => $row['changePct'] === 0 ? null : $row['changePct'],
            'shop' => $row['shop'],
            'action' => $action === null ? null : [
                'text' => $action->label($row['actionShop']),
                'icon' => self::icon($action),
                'caught' => $action === PriceChangeAction::WrongPriceCaught,
            ],
        ];
    }

    /**
     * @return 'shield-check'|'bell'|'check-circle'|'archive-box-x-mark'|'clock'
     */
    private static function icon(PriceChangeAction $action): string
    {
        return match ($action) {
            PriceChangeAction::WrongPriceCaught => 'shield-check',
            PriceChangeAction::Alert, PriceChangeAction::ConfirmedAlert, PriceChangeAction::ReachedAlertPrice => 'bell',
            PriceChangeAction::Confirmed => 'check-circle',
            PriceChangeAction::WentOutOfStock, PriceChangeAction::CouldNotRead => 'archive-box-x-mark',
            PriceChangeAction::Rechecking, PriceChangeAction::RecheckFailed => 'clock',
        };
    }
}
