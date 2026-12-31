<?php declare(strict_types=1);

namespace App\Jobs;

use App\Models\WebShopFinding;
use App\Services\ShopDiscovery\WebPageReads;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Reads one suggested page again. See {@see WebPageReads::recheck()}. */
#[Tries(1)]
#[Timeout(60)]
final class RecheckWebFinding implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public int $findingId) {}

    public function uniqueId(): string
    {
        return "recheck-web-finding:{$this->findingId}";
    }

    /** Frees the lock should the queued check be lost. */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(WebPageReads $reads): void
    {
        $finding = WebShopFinding::query()->with('product.shops', 'product.user')->find($this->findingId);

        if ($finding instanceof WebShopFinding) {
            $reads->recheck($finding);
        }
    }
}
