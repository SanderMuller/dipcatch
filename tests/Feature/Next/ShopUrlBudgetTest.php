<?php declare(strict_types=1);

use App\Actions\Shops\ProbeBudget;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Support\SessionKey;

/**
 * Changing a shop's address fetches the new page, so it spends from the same
 * per-account budget as adding a shop. Without it a script could make the
 * server fetch without limit, one host at a time.
 */
it('refuses a new shop URL once the account has used its fetch budget, and fetches nothing', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    $shop = Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1', 'current_price' => '5.00']);

    for ($i = 1; $i <= ProbeBudget::PER_MINUTE; $i++) {
        RateLimiter::increment('dipcatch:probe:user:' . $user->id);
    }

    Http::fake();
    $this->actingAs($user);

    $this->patch(route('app.products.shops.url', [$product, $shop]), ['url' => 'https://shop.example.com/p/2'])->assertRedirect();

    expect(session(SessionKey::FLASH_DATA))->toHaveKey('message')
        ->and(session(SessionKey::FLASH_DATA . '.message'))->toStartWith('You have checked too many links in the last minute.');

    Http::assertNothingSent();
    expect($shop->refresh()->url)->toBe('https://shop.example.com/p/1');
});
