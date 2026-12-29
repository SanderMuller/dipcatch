<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config()->set('dipcatch.slow_request_ms', 0);
});

it('logs where the time went in a slow signed-in request, without the address, the account or a value', function (): void {
    $user = User::factory()->create(['email' => 'robin@example.test']);
    $product = Product::factory()->for($user)->create(['title' => 'Arabica beans']);
    $log = Log::spy();

    $this->actingAs($user)->get(route('app.products.show', $product))->assertOk();

    $log->shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($user, $product): bool {
        $logged = json_encode($context, JSON_THROW_ON_ERROR);

        expect($message)->toBe('Slow request.')
            ->and($context['route'])->toBe('app.products.show')
            ->and($context['queries'])->toBeGreaterThan(5)
            ->and($context['slowest_queries'])->toHaveCount(3)
            ->and($context)->toHaveKeys(['ms', 'cpu_ms', 'db_ms', 'first_query_ms', 'new_connections', 'files_loaded', 'files_compiled', 'opcache', 'worker_idle_seconds'])
            ->and($logged)->not->toContain($user->email)->not->toContain($product->id)->not->toContain($product->title);

        return true;
    });
});

it('counts the requests of a worker, in total and by route, and only the queries of the request itself', function (): void {
    Route::get('/slow-test', static fn (): array => DB::select('select 1'))->name('slow-test');
    $this->actingAs(User::factory()->create());
    /** @var list<array<string, mixed>> $contexts */
    $contexts = [];
    Log::shouldReceive('warning')->twice()->andReturnUsing(function (string $message, array $context) use (&$contexts): void {
        $contexts[] = $context;
    });

    $this->get('/slow-test');
    DB::select('select 2');
    $this->get('/slow-test');

    expect(array_column($contexts, 'worker_request_of_route'))->toBe([1, 2])
        ->and($contexts[1]['worker_request'])->toBe(Arr::integer($contexts[0], 'worker_request') + 1)
        ->and(array_column($contexts, 'queries'))->toBe([1, 1]);
});

it('logs nothing for a fast request, or for a visitor who is not signed in', function (): void {
    $log = Log::spy();

    $this->get(route('home'))->assertOk();

    config()->set('dipcatch.slow_request_ms', 60_000);
    $this->actingAs(User::factory()->create())->get(route('app.support'))->assertOk();

    $log->shouldNotHaveReceived('warning');
});
