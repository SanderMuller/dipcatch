<?php declare(strict_types=1);

use App\Billing\StripeCustomers;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

beforeEach(function (): void {
    Cache::flush();
});

test('the account goes, with its products, once its address is typed', function (string $typed): void {
    $me = mobileUser(User::factory()->create(['email' => 'Robin@example.com']));
    $product = Product::factory()->for($me)->create();
    $other = Product::factory()->create();

    $this->deleteJson('/api/mobile/v1/account', ['email' => $typed])->assertNoContent();

    expect(User::query()->whereKey($me->id)->exists())->toBeFalse()
        ->and(Product::query()->pluck('id')->all())->toBe([$other->id])
        ->and($product->fresh())->toBeNull();
})->with(['as registered' => 'Robin@example.com', 'in another case' => 'ROBIN@EXAMPLE.COM', 'with a space from the keyboard' => 'robin@example.com ']);

test('another address deletes nothing', function (): void {
    $me = mobileUser(User::factory()->create(['email' => 'robin@example.com', 'stripe_id' => 'cus_robin']));
    $other = User::factory()->create(['email' => 'sam@example.com']);
    $customers = $this->mock(StripeCustomers::class);
    $customers->shouldNotReceive('delete');

    $this->deleteJson('/api/mobile/v1/account', ['email' => 'sam@example.com'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonPath('error.message', 'That is not the e-mail address of this account.');
    $this->deleteJson('/api/mobile/v1/account')->assertUnprocessable()->assertJsonPath('error.code', 'invalid_input');

    expect($me->fresh())->not->toBeNull()
        ->and($other->fresh())->not->toBeNull();
});

test('the Stripe customer goes with the account', function (): void {
    $me = mobileUser(User::factory()->create(['stripe_id' => 'cus_robin']));
    $customers = $this->mock(StripeCustomers::class);
    $customers->shouldReceive('delete')->once()->with('cus_robin');

    $this->deleteJson('/api/mobile/v1/account', ['email' => $me->email])->assertNoContent();

    expect($me->fresh())->toBeNull();
});

test('when Stripe cannot be reached the account stays, and the app may try again', function (): void {
    Exceptions::fake();
    $me = mobileUser(User::factory()->create(['stripe_id' => 'cus_robin']));
    $customers = $this->mock(StripeCustomers::class);
    $customers->shouldReceive('delete')->andThrow(new RuntimeException('Stripe is unreachable'));

    $this->deleteJson('/api/mobile/v1/account', ['email' => $me->email])
        ->assertServiceUnavailable()
        ->assertJsonPath('error.code', 'try_again_later')
        ->assertJsonPath('error.actions', ['try_again']);

    expect($me->fresh())->not->toBeNull();
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Stripe is unreachable');
});

test('a failure after the account is gone does not say that it still exists', function (): void {
    Exceptions::fake();
    $me = mobileUser();
    User::deleted(fn () => DB::afterCommit(fn (): never => throw new RuntimeException('The lock could not be released')));

    $this->deleteJson('/api/mobile/v1/account', ['email' => $me->email])->assertNoContent();

    expect(User::query()->whereKey($me->id)->exists())->toBeFalse();
    Exceptions::assertReported(RuntimeException::class);
});
