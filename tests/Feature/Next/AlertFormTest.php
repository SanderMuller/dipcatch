<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\UnitTargetGuide;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The 12-pack at €21.00 for 660 g wins at €31.8181… a kilo; one 55 g bar sells
 * for €2.99 elsewhere.
 *
 * @return array{User, Product, Shop, Shop}
 */
function alertFormProduct(bool $sized = true): array
{
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    $big = Shop::factory()->for($product)->create([
        'url' => 'https://ah.nl/p/12', 'currency' => 'EUR', 'current_price' => '21.00',
        ...($sized ? ['pack_quantity' => '660.00', 'pack_unit' => 'g'] : []),
    ]);
    $bar = Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/1', 'currency' => 'EUR', 'current_price' => '2.99', 'created_at' => now()->addMinute(),
        ...($sized ? ['pack_quantity' => '55.00', 'pack_unit' => 'g'] : []),
    ]);
    $product->refresh()->recomputeCheapestShop();

    return [$user, $product->refresh(), $big, $bar];
}

/**
 * The size the owner states for the pack they buy at a shop; empty removes it.
 *
 * @return TestResponse<Response>
 */
function statePackSize(Product $product, Shop $shop, string $amount, string $unit = 'g'): TestResponse
{
    return test()->patch(route('app.products.shops.pack-size', [$product, $shop]), ['amount' => $amount, 'unit' => $unit]);
}

/** @param  Closure(AssertableInertia): AssertableInertia  $expect */
function expectAlertForm(Product $product, Closure $expect): void
{
    test()->get(route('app.products.edit', $product))->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('alert', $expect));
}

it('saves the price for my pack as a price per kilo', function (): void {
    [$user, $product] = alertFormProduct();
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('unit', 'g')->etc());
    saveProductForm($product, ['unit_price_target' => '34.5454'])->assertSessionHasNoErrors();

    expect($product->refresh()->unit_price_target)->toBe('34.5454')
        ->and($product->unit_price_target_unit)->toBe('g')
        ->and($product->unit_price_target_shop_id)->toBeNull();
});

it('works a percentage under today\'s best out on the server', function (): void {
    [$user, $product, $big] = alertFormProduct();
    $this->actingAs($user);

    saveProductForm($product, ['pack_shop_id' => $big->id, 'alert_helper' => 'percent', 'alert_helper_value' => '10', 'unit_price_target' => '99'])->assertSessionHasNoErrors();

    // 10% under €31.8181… a kilo, cut to four decimals.
    expect($product->refresh()->unit_price_target)->toBe('28.6363');
});

it('works an amount under my pack\'s price out on the server', function (): void {
    [$user, $product, $big] = alertFormProduct();
    $this->actingAs($user);

    saveProductForm($product, ['pack_shop_id' => $big->id, 'alert_helper' => 'amount', 'alert_helper_value' => '2.00'])->assertSessionHasNoErrors();

    // €19.00 for 660 g.
    expect($product->refresh()->unit_price_target)->toBe('28.7878');
});

it('refuses an amount that takes the whole price of my pack', function (): void {
    [$user, $product, $big] = alertFormProduct();
    $this->actingAs($user);

    saveProductForm($product, ['pack_shop_id' => $big->id, 'alert_helper' => 'amount', 'alert_helper_value' => '21.00'])
        ->assertSessionHasErrors(['alert_helper_value' => 'Enter less than today’s price for your 660 g.']);

    expect($product->refresh()->unit_price_target)->toBeNull();
});

it('gives every pack to choose from, also when they have the same size', function (): void {
    [$user, $product] = alertFormProduct();
    $product->shops()->update(['pack_quantity' => '660.00', 'pack_unit' => 'g']);
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->has('packs', 2)->where('target', null)->etc());
});

it('saves a price for one shop\'s pack while no shop has a size', function (): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('unit', 'pack')->where('packs', [])->has('pinnablePacks', 2)->etc());
    saveProductForm($product, ['pack_shop_id' => $big->id, 'unit_price_target' => '22.80'])->assertSessionHasNoErrors();

    expect($product->refresh()->unit_price_target)->toBe('22.8000')
        ->and($product->unit_price_target_unit)->toBe('pack')
        ->and($product->unit_price_target_shop_id)->toBe($big->id)
        ->and($product->isAtTarget())->toBeTrue();
});

it('moves a pack target to another shop as a new target', function (): void {
    [$user, $product, $big, $bar] = alertFormProduct(sized: false);
    $product->forceFill([
        'unit_price_target' => '22.80', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $big->id,
        'unit_price_notified' => '21.00', 'unit_price_notified_unit' => 'pack', 'unit_price_notified_at' => now(),
    ])->save();
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('packShopId', $big->id)->where('target', '22.8')->etc());
    saveProductForm($product, ['pack_shop_id' => $bar->id])->assertSessionHasNoErrors();

    expect($product->refresh()->unit_price_target_shop_id)->toBe($bar->id)
        ->and($product->unit_price_notified)->toBeNull();
});

it('refuses a pack of another product', function (): void {
    [$user, $product] = alertFormProduct(sized: false);
    $elsewhere = Shop::factory()->for(Product::factory()->for($user))->create();
    $this->actingAs($user);

    saveProductForm($product, ['pack_shop_id' => $elsewhere->id, 'unit_price_target' => '22.80'])
        ->assertSessionHasErrors(['pack_shop_id' => 'Pick the pack you buy.']);

    expect($product->refresh()->unit_price_target)->toBeNull();
});

it('names a pack target that waits for its shop\'s size on a product that compares per kilo', function (): void {
    [$user, $product, $big, $bar] = alertFormProduct(sized: false);
    $product->forceFill(['unit_price_target' => '22.80', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $big->id])->save();
    $bar->forceFill(['pack_quantity' => '55.00', 'pack_unit' => 'g'])->save();
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert
        ->where('unit', 'g')
        ->where('target', null)
        ->where('suspended.notice', fn (string $notice): bool => str_contains($notice, 'stays until that shop says how much is in its pack'))
        ->etc());
    // Saving something else leaves it alone.
    saveProductForm($product, ['title' => 'Renamed'])->assertSessionHasNoErrors();

    expect($product->refresh()->unit_price_target_unit)->toBe('pack');
});

it('lets the wizard save a price for one shop\'s pack', function (): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $this->actingAs($user);

    $this->put(route('app.products.alert.update', $product), alertFields(wizardStep($product, 3), ['pack_shop_id' => $big->id, 'unit_price_target' => '22.80']))
        ->assertSessionHasNoErrors();

    expect($product->refresh()->unit_price_target_unit)->toBe('pack')
        ->and($product->unit_price_target_shop_id)->toBe($big->id);
});

it('gives the product a price per kilo when the owner states the size of the pack they buy', function (): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $this->actingAs($user);

    statePackSize($product, $big, '660')->assertSessionHasNoErrors();
    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert
        ->where('unit', 'g')
        // The size stays changeable and removable once the product compares per kilo.
        ->where('packs.0.shopId', $big->id)
        ->where('packs.0.ownerAmount', '660')
        ->where('packs.0.ownerUnit', 'g')
        ->etc());

    expect($big->refresh()->owner_pack_quantity)->toBe('660.00')
        ->and($product->refresh()->best_value_shop_id)->toBe($big->id);
});

it('refuses an amount that is not a number', function (string $input): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $this->actingAs($user);

    statePackSize($product, $big, $input)->assertSessionHasErrors('amount');

    expect($big->refresh()->owner_pack_quantity)->toBeNull();
})->with(['a box', '1 pack', '0']);

it('removes the size the owner stated and goes back to a price for the pack', function (): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $this->actingAs($user);

    statePackSize($product, $big, '660')->assertSessionHasNoErrors();
    statePackSize($product, $big, '')->assertSessionHasNoErrors();
    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('unit', 'pack')->where('packs', [])->etc());

    expect($big->refresh()->owner_pack_quantity)->toBeNull();
});

it('names the size the shop states beside the one the owner stated', function (): void {
    [, $product, $big] = alertFormProduct(sized: false);
    $big->forceFill(['owner_pack_quantity' => '660.00', 'owner_pack_unit' => 'g', 'pack_quantity' => '600.00', 'pack_unit' => 'g'])->save();
    $product->refresh()->recomputeCheapestShop();

    $packs = new UnitTargetGuide($product->refresh())->packs();

    expect($packs[0]['ownerSize'])->toBe('660 g')
        ->and($packs[0]['shopSays'])->toBe('600 g');
});

it('drops the size error once a size saves', function (): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $this->actingAs($user);

    statePackSize($product, $big, 'a box')->assertSessionHasErrors('amount');
    statePackSize($product, $big, '660')->assertSessionHasNoErrors();
});

it('loads the target again when a size turns a pack target into a price per kilo', function (): void {
    [$user, $product, $big, $bar] = alertFormProduct(sized: false);
    // The bar has a size, so the product compares per kilo; the 12-pack does not.
    $bar->forceFill(['pack_quantity' => '55.00', 'pack_unit' => 'g'])->save();
    $product->forceFill(['unit_price_target' => '22.80', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $big->id])->save();
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('target', null)->etc());
    statePackSize($product, $big, '660')->assertSessionHasNoErrors();
    // €22.80 for 660 g.
    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('target', '34.5454')->where('suspended', null)->etc());
});

it('saves a title while the pinned shop of an untouched pack target has sold out', function (): void {
    [$user, $product, $big] = alertFormProduct(sized: false);
    $product->forceFill(['unit_price_target' => '22.80', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $big->id])->save();
    $this->actingAs($user);

    $form = $this->get(route('app.products.edit', $product))->assertOk();
    $big->forceFill(['current_in_stock' => false])->save();

    saveProductForm($product, ['title' => 'Renamed'], $form)->assertSessionHasNoErrors();

    expect($product->refresh()->title)->toBe('Renamed')
        ->and($product->unit_price_target_shop_id)->toBe($big->id);
});

it('takes an amount off the chosen pack, and a percentage off today\'s best', function (): void {
    [$user, $product, , $bar] = alertFormProduct();
    $this->actingAs($user);

    saveProductForm($product, ['pack_shop_id' => $bar->id, 'alert_helper' => 'amount', 'alert_helper_value' => '0.50'])->assertSessionHasNoErrors();

    // €2.49 for the chosen 55 g.
    expect($product->refresh()->unit_price_target)->toBe('45.2727');

    saveProductForm($product, ['pack_shop_id' => $bar->id, 'alert_helper' => 'percent', 'alert_helper_value' => '10'])->assertSessionHasNoErrors();

    // 10% under the best value, the 660 g at €21.00, whichever pack is chosen.
    expect($product->refresh()->unit_price_target)->toBe('28.6363');
});

it('refuses a percentage of a hundred or more', function (): void {
    [$user, $product] = alertFormProduct();
    $this->actingAs($user);

    saveProductForm($product, ['alert_helper' => 'percent', 'alert_helper_value' => '100'])
        ->assertSessionHasErrors(['alert_helper_value' => 'Enter a percentage between 0 and 100.']);
});

it('still offers to remove a size the owner stated in another unit than the product compares in', function (): void {
    [$user, $product] = alertFormProduct();
    $odd = Shop::factory()->for($product)->create(['url' => 'https://spar.nl/p/1', 'currency' => 'EUR', 'current_price' => '3.00', 'owner_pack_quantity' => '100.00', 'owner_pack_unit' => 'ml']);
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert
        ->where('strandedSizes', [['shopId' => $odd->id, 'shop' => 'SPAR', 'size' => '100 ml']])
        ->etc());
    statePackSize($product, $odd, '')->assertSessionHasNoErrors();
    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('strandedSizes', [])->etc());

    expect($odd->refresh()->owner_pack_quantity)->toBeNull();
});

it('does not call a size in the comparison unit stranded when its shop is only sold out', function (): void {
    [$user, $product] = alertFormProduct();
    Shop::factory()->for($product)->create(['url' => 'https://spar.nl/p/1', 'currency' => 'EUR', 'current_price' => '3.00', 'current_in_stock' => false, 'owner_pack_quantity' => '100.00', 'owner_pack_unit' => 'g']);
    $this->actingAs($user);

    expectAlertForm($product, fn (AssertableInertia $alert): AssertableInertia => $alert->where('strandedSizes', [])->etc());
});

it('saves a helper target after a stranded size is removed', function (): void {
    [$user, $product] = alertFormProduct();
    $odd = Shop::factory()->for($product)->create(['url' => 'https://spar.nl/p/1', 'currency' => 'EUR', 'current_price' => '3.00', 'owner_pack_quantity' => '100.00', 'owner_pack_unit' => 'ml']);
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);

    statePackSize($product, $odd, '')->assertSessionHasNoErrors();
    saveProductForm($product, ['alert_helper' => 'percent', 'alert_helper_value' => '10'])->assertSessionHasNoErrors();

    expect($product->refresh()->unit_price_target)->toBe('28.6363');
});
