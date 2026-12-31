<?php declare(strict_types=1);

namespace App\Charts;

use App\Models\PriceDropEvent;
use App\Models\User;
use App\Support\MoneyFormatter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What the alerts saved, by month, over the last year.
 *
 * One dataset per currency and no conversion: adding cents of one currency to
 * cents of another produces a number that means nothing, and the admin revenue
 * figures already refuse to do it.
 */
final readonly class SavingsByMonthSeries
{
    private const int MONTHS = 12;

    public function __construct(private User $user) {}

    /**
     * True once a drop has fired. An empty twelve-month axis says nothing, so
     * the dashboard leaves the chart out until there is something to plot.
     */
    public function hasData(): bool
    {
        return PriceDropEvent::query()->where('user_id', $this->user->id)->exists();
    }

    /**
     * For `<SavingsChart>`: the months, and one series per currency, never
     * converted. `texts` are the amounts in words.
     *
     * @return array{months: list<array{short: string, long: string}>, series: list<array{currency: string, label: string, values: list<float>, texts: list<string>}>}
     */
    public function chart(): array
    {
        $data = $this->data();
        $start = $this->start();

        return [
            'months' => array_map(static fn (int $index): array => [
                'short' => $start->addMonths($index)->translatedFormat("M 'y"),
                'long' => $start->addMonths($index)->translatedFormat('F Y'),
            ], array_keys($data['labels'])),
            'series' => array_map(static fn (array $dataset): array => [
                'currency' => $dataset['currency'],
                'label' => $dataset['label'],
                'values' => $dataset['data'],
                'texts' => array_map(static fn (float $amount): string => MoneyFormatter::format((string) $amount, $dataset['currency']), $dataset['data']),
            ], $data['datasets']),
        ];
    }

    /**
     * @return array{datasets: list<array{label: string, currency: string, data: list<float>}>, labels: list<string>}
     */
    public function data(): array
    {
        $start = $this->start();

        $labels = [];
        $keys = [];

        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $start->addMonths($i);
            $labels[] = $month->format('M Y');
            $keys[] = $month->format('Y-m');
        }

        $datasets = [];

        foreach ($this->aggregate($start) as $currency => $monthly) {
            $row = [];

            foreach ($keys as $key) {
                $row[] = $monthly[$key] ?? 0.0;
            }

            $datasets[] = [
                'label' => MoneyFormatter::symbol($currency) . ' saved',
                'currency' => mb_strtoupper($currency),
                'data' => $row,
            ];
        }

        return ['datasets' => $datasets, 'labels' => $labels];
    }

    private function start(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfMonth()->subMonths(self::MONTHS - 1);
    }

    /** A declared string return keeps the key type of the map below. */
    private static function monthKey(CarbonInterface $dt): string
    {
        return $dt->format('Y-m');
    }

    /**
     * @return array<string, array<string, float>> currency => yyyy-mm => summed drop
     */
    private function aggregate(CarbonImmutable $start): array
    {
        $rows = PriceDropEvent::query()
            ->where('user_id', $this->user->id)
            ->where('fired_at', '>=', $start)
            ->get(['currency', 'drop_abs', 'fired_at']);

        $out = [];

        foreach ($rows as $event) {
            $firedAt = $event->fired_at;

            if (! $firedAt instanceof CarbonInterface) {
                continue;
            }

            $currency = is_string($event->currency) && $event->currency !== '' ? $event->currency : 'EUR';
            $month = self::monthKey($firedAt);

            $current = $out[$currency][$month] ?? 0.0;
            $out[$currency][$month] = $current + (float) $event->drop_abs;
        }

        ksort($out);

        return $out;
    }
}
