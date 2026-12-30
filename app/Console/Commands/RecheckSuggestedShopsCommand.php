<?php declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WebFindingStatus;
use App\Jobs\RecheckWebFinding;
use App\Models\WebShopFinding;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Support\Facades\Config;

#[Signature('dipcatch:recheck-suggested-shops {--limit=200 : Suggestions per run}')]
#[Description('Read suggested shop pages again after a week, and drop the suggestions whose product is gone.')]
final class RecheckSuggestedShopsCommand extends Command
{
    public function handle(): int
    {
        $due = WebShopFinding::query()
            ->where('status', WebFindingStatus::Proposed)
            ->whereNull('dismissed_at')
            ->where('read_at', '<=', now()->subDays(Config::integer('dipcatch.web_discovery.recheck_after_days')))
            ->where(static fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->whereHas('product', static fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->where('active', true))
            ->oldest('read_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get(['id']);

        // A job per page: together the reads can outlast the few minutes the
        // app stays awake after a scheduled run.
        foreach ($due as $finding) {
            dispatch(new RecheckWebFinding($finding->id));
        }

        $this->info("Queued {$due->count()} suggestions.");

        return self::SUCCESS;
    }
}
