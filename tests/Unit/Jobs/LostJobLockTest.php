<?php declare(strict_types=1);

use App\Jobs\ConfirmPackSize;
use App\Jobs\LookUpBolOffers;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Date;

afterEach(function (): void {
    Date::setTestNow();
});

it('keeps the lock while the job can still be waiting, and frees it after an hour when the job is lost', function (ShouldBeUnique $job): void {
    $now = CarbonImmutable::parse('2026-01-01 07:00:00');
    Date::setTestNow($now);
    $lock = new UniqueLock(new Repository(new ArrayStore()));

    // Queued, and then lost: no worker ever starts the job to release this.
    expect($lock->acquire($job))->toBeTrue();

    Date::setTestNow($now->addMinutes(59));
    expect($lock->acquire($job))->toBeFalse();

    Date::setTestNow($now->addMinutes(61));
    expect($lock->acquire($job))->toBeTrue();
})->with([
    'pack size check' => fn (): ConfirmPackSize => new ConfirmPackSize('1', 'Vitamine C'),
    'bol.com lookup' => fn (): LookUpBolOffers => new LookUpBolOffers('1'),
]);
