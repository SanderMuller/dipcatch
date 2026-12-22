<?php declare(strict_types=1);

namespace App\Analytics\Console;

use App\Analytics\Enums\StatPeriod;
use App\Analytics\PageViewStats;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

#[Description('Roll up one day of page views into daily totals')]
#[Signature('analytics:rollup {--date= : The day to roll up, as YYYY-MM-DD. Defaults to yesterday.}')]
final class RollupCommand extends Command
{
    public function handle(PageViewStats $stats): int
    {
        $option = $this->option('date');

        try {
            $day = is_string($option) && $option !== ''
                ? CarbonImmutable::createFromFormat('!Y-m-d', $option, config()->string('app.timezone'))
                : Date::now()->toImmutable()->subDay()->startOfDay();
        } catch (InvalidFormatException) {
            $day = false;
        }

        if (! $day instanceof CarbonImmutable) {
            $this->error('The date must look like 2026-11-20.');

            return self::INVALID;
        }

        $oldestComplete = Date::now()->toImmutable()->startOfDay()->subDays(config()->integer('analytics.retention.anonymous_days', 32) - 1);

        if ($day->lessThan($oldestComplete)) {
            $this->error("The raw page views for {$day->toDateString()} may already be pruned, so a rollup would overwrite its totals with partial counts. The oldest day that can be rolled up is {$oldestComplete->toDateString()}.");

            return self::FAILURE;
        }

        $count = $stats->rollup($day);

        $this->info("Rolled up {$day->toDateString()}: {$count} rows.");

        foreach (StatPeriod::cases() as $period) {
            $start = $period->startOf($day);

            if ($start->lessThan($oldestComplete)) {
                $this->warn("Skipped the {$period->value} from {$start->toDateString()}: it starts before {$oldestComplete->toDateString()}, so its raw page views may already be pruned.");

                continue;
            }

            $stats->rollupPeriod($period, $start);
        }

        return self::SUCCESS;
    }
}
