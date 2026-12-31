<?php declare(strict_types=1);

use App\Enums\CategorySource;
use App\Enums\PriceDisplay;
use App\Enums\ProductCategory;
use App\Enums\ShopHealth;
use App\Enums\TrackingIdea;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\TypeSafe\CategorisationBudget;
use App\Services\TypeSafe\TypeSafeClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A product with one 1 kg shop at €10.00, so it compares per kilo and the
 * form takes a target per kilo.
 *
 * @param  array<model-property<Product>, mixed>  $attributes
 */
function editFormSizedProduct(User $user, array $attributes = []): Product
{
    $product = Product::factory()->for($user)->create(['currency' => 'EUR', ...$attributes]);
    Shop::factory()->for($product)->create([
        'currency' => 'EUR', 'current_price' => '10.00', 'pack_quantity' => '1000.00', 'pack_unit' => 'g',
    ]);

    return $product->refresh();
}

/** @return TestResponse<Response> */
function openEditForm(Product $product): TestResponse
{
    return test()->get(route('app.products.edit', $product))->assertOk();
}

/**
 * "Suggest a category" on the form.
 *
 * @return TestResponse<Response>
 */
function askForCategory(Product $product): TestResponse
{
    return test()->postJson(route('app.products.category-suggestion.store', $product));
}

it('loads the product into the form', function (): void {
    $user = User::factory()->create();
    $product = editFormSizedProduct($user, [
        'title' => 'Coffee beans 1 kg',
        'unit_price_target' => '12.50',
        'unit_price_target_unit' => 'g',
    ]);

    $this->actingAs($user);

    openEditForm($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('products/edit')
        ->where('title', 'Edit product')
        ->where('product.title', 'Coffee beans 1 kg')
        ->where('alert.target', '12.5')
        ->where('alert.unit', 'g'));
});

it('saves every field the old Filament form carried', function (): void {
    $user = User::factory()->create();
    $product = editFormSizedProduct($user, ['active' => true]);

    $this->actingAs($user);

    saveProductForm($product, [
        'title' => '  Beemster 48+ 150 g  ',
        'image_url' => 'https://example.test/pack.jpg',
        'currency' => 'EUR',
        'unit_price_target' => '11.0000',
        'active' => false,
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('app.products.show', $product));

    $fresh = $product->fresh();

    expect($fresh?->title)->toBe('Beemster 48+ 150 g')
        ->and($fresh?->image_url)->toBe('https://example.test/pack.jpg')
        ->and((string) $fresh?->unit_price_target)->toBe('11.0000')
        ->and($fresh?->unit_price_target_unit)->toBe('g')
        ->and($fresh?->active)->toBeFalse();
});

it('reads an empty field as no alert of that kind', function (): void {
    $user = User::factory()->create();
    $product = editFormSizedProduct($user, ['unit_price_target' => '4.00', 'unit_price_target_unit' => 'g']);

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('alert.target'))->toBe('4');
    saveProductForm($product, ['unit_price_target' => '   '])->assertSessionHasNoErrors();

    $fresh = $product->fresh();

    expect($fresh?->unit_price_target)->toBeNull()
        ->and($fresh?->unit_price_target_unit)->toBeNull();
});

it('clears a stale target latch when the target changes through the edit form', function (): void {
    $user = User::factory()->create();
    $product = editFormSizedProduct($user, [
        'unit_price_target' => '5.50',
        'unit_price_target_unit' => 'g',
        'unit_price_notified' => '5.38',
        'unit_price_notified_unit' => 'g',
        'unit_price_notified_at' => now(),
    ]);

    $this->actingAs($user);

    saveProductForm($product, ['unit_price_target' => '6.00']);

    $fresh = $product->fresh();

    expect((string) $fresh?->unit_price_target)->toBe('6.0000')
        ->and($fresh?->unit_price_notified)->toBeNull()
        ->and($fresh?->unit_price_notified_at)->toBeNull();
});

it('leaves an armed latch alone when the edit form does not change the target', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create([
        'user_id' => $user->id,
        'unit_price_target' => '5.50',
        'unit_price_target_unit' => 'g',
        'unit_price_notified' => '5.38',
        'unit_price_notified_unit' => 'g',
        'unit_price_notified_at' => now(),
    ]);

    $this->actingAs($user);

    saveProductForm($product, ['title' => 'A different title'])->assertSessionHasNoErrors();

    $fresh = $product->fresh();

    expect((string) $fresh?->unit_price_notified)->toBe('5.3800')
        ->and($fresh?->unit_price_notified_at)->not->toBeNull();
});

it('refuses a target of zero rather than alerting on every price', function (): void {
    $user = User::factory()->create();
    $product = editFormSizedProduct($user, ['unit_price_target' => '8.00', 'unit_price_target_unit' => 'g']);

    $this->actingAs($user);

    saveProductForm($product, ['unit_price_target' => '0'])->assertSessionHasErrors('unit_price_target');

    expect((string) $product->fresh()?->unit_price_target)->toBe('8.0000');
});

it('refuses a title that is not there', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Kept']);

    $this->actingAs($user);

    saveProductForm($product, ['title' => ''])->assertSessionHasErrors('title');

    expect($product->fresh()?->title)->toBe('Kept');
});

it('refuses an image url whose scheme is not http(s)', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'image_url' => null]);

    $this->actingAs($user);

    saveProductForm($product, ['image_url' => 'ftp://example.test/pack.jpg'])->assertSessionHasErrors('image_url');

    expect($product->fresh()?->image_url)->toBeNull();
});

it('offers the images the shops reported', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    Shop::factory()->create([
        'product_id' => $product->id,
        'host' => 'ah.nl',
        'image_url' => 'https://static.ah.test/pack.jpg',
    ]);

    $this->actingAs($user);

    openEditForm($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('shopImages', 1)
        ->where('shopImages.0.url', 'https://static.ah.test/pack.jpg'));
});

it('deletes the product on request', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $this->delete(route('app.products.destroy', $product))->assertRedirect(route('app.products.index'));

    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();
});

it('refuses to open, save or delete somebody elses product', function (): void {
    $this->actingAs(User::factory()->create());

    $stranger = Product::factory()->create(['title' => 'Theirs', 'suggested_category' => ProductCategory::CoffeeTea]);

    $this->get(route('app.products.edit', $stranger))->assertNotFound();
    $this->put(route('app.products.update', $stranger), [
        'title' => 'Mine', 'currency' => 'EUR', 'active' => true, 'alert_state' => 'x', 'alert_helper' => 'price',
    ])->assertNotFound();
    $this->delete(route('app.products.destroy', $stranger))->assertNotFound();
    askForCategory($stranger)->assertNotFound();
    $this->post(route('app.products.category-suggestion.accept', $stranger))->assertNotFound();
    $this->post(route('app.products.category-suggestion.decline', $stranger))->assertNotFound();

    expect($stranger->fresh())
        ->title->toBe('Theirs')
        ->category->toBeNull()
        ->suggested_category->toBe(ProductCategory::CoffeeTea);
});

it('reaches the form from the product page', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    // The page builds the link to the form from the product's id.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.id', $product->id));
    $this->get(route('app.products.edit', $product))->assertOk();
});

it('opens a shop for editing from the product page and saves a note', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    $shop = Shop::factory()->create(['product_id' => $product->id, 'notes' => null]);

    $this->actingAs($user);

    // What the edit panel opens with.
    expect(shopRowOn(openProductPage($product), $shop->host))->toMatchArray(['id' => $shop->id, 'url' => $shop->url, 'notes' => null]);

    $this->patch(route('app.products.shops.notes', [$product, $shop]), ['notes' => "ships only to NL\ncoupon CODE10"])
        ->assertInertiaFlash('message', 'Notes saved');

    expect($shop->fresh()?->notes)->toBe("ships only to NL\ncoupon CODE10");
});

it('refuses to open a shop on somebody elses product', function (): void {
    $this->actingAs(User::factory()->create());

    $product = Product::factory()->create();
    $stranger = Shop::factory()->create(['product_id' => $product->id]);
    $mine = Product::factory()->create(['user_id' => auth()->id()]);

    foreach ([$mine, $product] as $target) {
        $this->patch(route('app.products.shops.url', [$target, $stranger]), ['url' => 'https://shop.example.com/p/9'])->assertNotFound();
        $this->patch(route('app.products.shops.pack-size', [$target, $stranger]), ['amount' => '500', 'unit' => 'g'])->assertNotFound();
        $this->delete(route('app.products.shops.destroy', [$target, $stranger]))->assertNotFound();
    }

    expect($stranger->fresh()?->url)->toBe($stranger->url)
        ->and($stranger->fresh()?->owner_pack_quantity)->toBeNull();
});

it('refuses a shop of my own that belongs to another product', function (): void {
    // The policy would allow it — it is this account's shop. The page must
    // still refuse: it would edit or delete something nobody can see on it.
    $user = User::factory()->create();
    $shown = Product::factory()->create(['user_id' => $user->id]);
    $elsewhere = Product::factory()->create(['user_id' => $user->id]);
    $shop = Shop::factory()->create([
        'product_id' => $elsewhere->id,
        'notes' => 'untouched',
        'current_price' => '10.00',
    ]);

    $this->actingAs($user);

    expect(openProductPage($shown)->inertiaProps('shops.rows'))->toBeEmpty();

    $this->patch(route('app.products.shops.url', [$shown, $shop]), ['url' => 'https://shop.example.com/p/9'])->assertNotFound();
    $this->patch(route('app.products.shops.notes', [$shown, $shop]), ['notes' => 'changed'])->assertNotFound();
    $this->patch(route('app.products.shops.pack-size', [$shown, $shop]), ['amount' => '500', 'unit' => 'g'])->assertNotFound();
    $this->delete(route('app.products.shops.destroy', [$shown, $shop]))->assertNotFound();

    $untouched = $shop->fresh();

    expect($untouched?->notes)->toBe('untouched')
        ->and((string) $untouched?->current_price)->toBe('10.00')
        ->and($untouched?->owner_pack_quantity)->toBeNull();
});

it('saves a category chosen by hand and marks it as the users choice', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(data_get(openEditForm($product)->inertiaProps('categoryGroups'), '*.options.*.value'))->toEqualCanonicalizing(ProductCategory::values());
    saveProductForm($product, ['category' => 'food.coffee_tea'])->assertSessionHasNoErrors();

    $fresh = $product->fresh();

    expect($fresh?->category)->toBe(ProductCategory::CoffeeTea)
        ->and($fresh?->category_set_by)->toBe(CategorySource::User);
});

it('marks a cleared category as the users choice so nothing fills it again', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()
        ->categorised(ProductCategory::CoffeeTea, CategorySource::Auto)
        ->create(['user_id' => $user->id, 'suggested_category' => ProductCategory::SnacksSweets]);

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('product.category'))->toBe('food.coffee_tea');
    saveProductForm($product, ['category' => ''])->assertSessionHasNoErrors();

    $fresh = $product->fresh();

    expect($fresh?->category)->toBeNull()
        ->and($fresh?->category_set_by)->toBe(CategorySource::User)
        // A stored suggestion is offered whenever the category is empty, so
        // one left from before would come straight back.
        ->and($fresh?->suggested_category)->toBeNull();
});

it('keeps an automatic category as automatic when the form is saved without touching it', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()
        ->categorised(ProductCategory::CoffeeTea, CategorySource::Auto)
        ->create(['user_id' => $user->id]);

    $this->actingAs($user);

    saveProductForm($product, ['title' => 'Renamed'])->assertSessionHasNoErrors();

    expect($product->fresh()?->category_set_by)->toBe(CategorySource::Auto);
});

it('rejects a category the taxonomy does not know', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    saveProductForm($product, ['category' => 'food.unicorns'])->assertSessionHasErrors('category');

    expect($product->fresh()?->category)->toBeNull();
});

it('keeps a category the automatic job wrote while the form was open', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $form = openEditForm($product);
    expect($form->inertiaProps('product.category'))->toBe('');

    $product->forceFill(['category' => ProductCategory::CoffeeTea, 'category_set_by' => CategorySource::Auto])->save();

    saveProductForm($product, ['title' => 'Renamed while sorting'], $form)->assertSessionHasNoErrors();

    $fresh = $product->fresh();

    expect($fresh?->category)->toBe(ProductCategory::CoffeeTea)
        ->and($fresh?->category_set_by)->toBe(CategorySource::Auto);
});

it('names the unit once the shops have read a pack size', function (string $unit, string $expected): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->for($product)->create(['pack_quantity' => 500, 'pack_unit' => $unit]);

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('alert.comparesIn'))->toBe($expected);
})->with([
    'grams' => ['g', 'per kilo'],
    'millilitres' => ['ml', 'per litre'],
    'pieces' => ['piece', 'per piece'],
]);

it('names the unit the comparison actually uses when the shops disagree', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->count(2)->for($product)->create(['pack_quantity' => 500, 'pack_unit' => 'g']);
    // One shop reporting pieces against two reporting grams is ordinary, and
    // best value compares inside the larger group, so the label follows it
    // rather than offering a choice the reader does not have.
    Shop::factory()->for($product)->create(['pack_quantity' => 12, 'pack_unit' => 'piece']);

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('alert.comparesIn'))->toBe('per kilo');
});

it('asks for the price of one shop\'s pack while no shop has read a pack size', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->for($product)->create(['current_price' => '3.00', 'pack_quantity' => null, 'pack_unit' => null]);

    $this->actingAs($user);

    openEditForm($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alert.unit', 'pack')
        // What decides between the two forms of the target.
        ->where('alert.packs', [])
        ->has('alert.pinnablePacks', 1));

    expect($product->comparablePacks()->unit())->toBeNull();
});

it('shows a free account the suggestion button disabled, with the way to Pro', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake();
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    openEditForm($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.category', '')
        ->where('categoryHelp.canAsk', false)
        ->where('categoryHelp.suggestion', null));
    askForCategory($product)->assertForbidden();

    Http::assertNothingSent();
});

it('hides the suggestion button without a key, and when a category is already set', function (): void {
    config()->set('services.typesafe.key', '');
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('categoryHelp'))->toBeNull();
    askForCategory($product)->assertForbidden();

    config()->set('services.typesafe.key', 'test-key');
    $sorted = Product::factory()->categorised(ProductCategory::PetFood)->create(['user_id' => $user->id]);

    // The page shows the button only while its category field is empty.
    expect(openEditForm($sorted)->inertiaProps('product.category'))->toBe(ProductCategory::PetFood->value)
        ->and(openEditForm($sorted)->inertiaProps('categoryHelp.suggestion'))->toBeNull();
});

it('suggests a category to a Pro account, which can use it and save it as its own choice', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake([TypeSafeClient::ENDPOINT => Http::response(typesafeAnswer(['food' => 0.95, 'home' => 0.05], ['food' => ['coffee_tea' => 0.95, 'pantry' => 0.05]]))]);
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Aroma Rood 500 g']);

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('categoryHelp.canAsk'))->toBeTrue();
    askForCategory($product)
        ->assertOk()
        ->assertJsonPath('suggestion', ['value' => 'food.coffee_tea', 'label' => 'Coffee & tea'])
        ->assertJsonPath('message', null);
    expect($product->fresh()?->category)->toBeNull();

    saveProductForm($product, ['category' => 'food.coffee_tea'])->assertSessionHasNoErrors();

    Http::assertSentCount(1);
    expect($product->fresh()?->category)->toBe(ProductCategory::CoffeeTea)
        ->and($product->fresh()?->category_set_by)->toBe(CategorySource::User);
});

it('drops a declined suggestion and leaves the category empty', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake([TypeSafeClient::ENDPOINT => Http::response(typesafeAnswer(['food' => 0.95, 'home' => 0.05], ['food' => ['coffee_tea' => 0.95, 'pantry' => 0.05]]))]);
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    askForCategory($product)->assertJsonPath('suggestion.value', 'food.coffee_tea');
    $this->post(route('app.products.category-suggestion.decline', $product))->assertRedirect();

    openEditForm($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.category', '')
        ->where('categoryHelp.suggestion', null)
        ->where('categoryHelp.canAsk', true));
});

it('says so when the suggestion request fails, and stores nothing', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake([TypeSafeClient::ENDPOINT => Http::response([], 401)]);
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    askForCategory($product)
        ->assertJsonPath('suggestion', null)
        ->assertJsonPath('message', 'No suggestion right now. Try again in a moment.');

    expect($product->fresh()?->category)->toBeNull();
});

it('keeps a suggestion, so the next visit shows it without asking again', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake([TypeSafeClient::ENDPOINT => Http::response(typesafeAnswer(['food' => 0.95, 'home' => 0.05], ['food' => ['coffee_tea' => 0.95, 'pantry' => 0.05]]))]);
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    askForCategory($product)->assertOk();

    expect($product->fresh()?->suggested_category)->toBe(ProductCategory::CoffeeTea)
        ->and(openEditForm($product)->inertiaProps('categoryHelp.suggestion'))->toBe(['value' => 'food.coffee_tea', 'label' => 'Coffee & tea']);

    askForCategory($product)->assertJsonPath('suggestion.value', 'food.coffee_tea');

    Http::assertSentCount(1);
});

it('forgets a declined suggestion as the users decision, and a saved category clears it', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create();
    subscribeUser($user);
    $declined = Product::factory()->create(['user_id' => $user->id, 'suggested_category' => ProductCategory::CoffeeTea]);
    $accepted = Product::factory()->create(['user_id' => $user->id, 'suggested_category' => ProductCategory::CoffeeTea]);

    $this->actingAs($user);

    $this->post(route('app.products.category-suggestion.decline', $declined))->assertRedirect();
    saveProductForm($accepted, ['category' => 'food.coffee_tea'])->assertSessionHasNoErrors();

    expect($declined->fresh()?->suggested_category)->toBeNull()
        ->and($declined->fresh()?->category_set_by)->toBe(CategorySource::User)
        ->and($accepted->fresh()?->suggested_category)->toBeNull()
        ->and($accepted->fresh()?->category)->toBe(ProductCategory::CoffeeTea);
});

it('tells a Pro account when the daily suggestion budget is spent, and sends nothing', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    config()->set('dipcatch.categories.daily_limit_per_user', 1);
    Http::fake();
    $user = User::factory()->create();
    subscribeUser($user);
    RateLimiter::increment(CategorisationBudget::userKey($user), 86400);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $answer = askForCategory($product)->assertJsonPath('suggestion', null);
    expect($answer->json('message'))->toContain("You have used today's suggestions.");

    Http::assertNothingSent();
});

it('shows what the best value costs now beside the target', function (): void {
    // Setting a target means picking a number relative to today's price. Asking
    // the reader to remember it, or to open the product page in another tab,
    // is the difference between a considered figure and a guess.
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    // The Lay's case, where the two answers are different shops: ah is the
    // smaller outlay, dirk the better value.
    foreach ([
        ['host' => 'ah.nl', 'price' => '2.19', 'quantity' => '200.00'],
        ['host' => 'dirk.nl', 'price' => '2.45', 'quantity' => '300.00'],
    ] as $row) {
        Shop::factory()->for($product)->create(['url' => 'https://' . $row['host'] . '/p/1'])
            ->forceFill([
                'currency' => 'EUR',
                'current_price' => $row['price'],
                'current_in_stock' => true,
                'pack_quantity' => $row['quantity'],
                'pack_unit' => 'g',
            ])->save();
    }

    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    // The per-unit target is anchored to the best value, not to the
    // smallest outlay, €2.19 at Albert Heijn.
    expect(openEditForm($product)->inertiaProps('alert.today'))->toBe('Now €8.17 /kg at Dirk.');
});

it('offers no target field when no shop has a price to buy at', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create(['current_price' => null]);

    $this->actingAs($user);

    openEditForm($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alert.packs', [])
        ->where('alert.pinnablePacks', []));
});

it('anchors to a shop a shopper can actually buy from', function (): void {
    // A dead shop still states a size, so it can still resolve a unit price —
    // but it cannot win the ranking, and naming it here would put a figure on
    // this form that no other surface and no alert agrees with.
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    Shop::factory()->for($product)->create(['url' => 'https://live.nl/p/1'])
        ->forceFill([
            'currency' => 'EUR', 'current_price' => '10.00', 'current_in_stock' => true,
            'pack_quantity' => '500.00', 'pack_unit' => 'g',
        ])->save();

    Shop::factory()->for($product)->create(['url' => 'https://dead.nl/p/1'])
        ->forceFill([
            'currency' => 'EUR', 'current_price' => '1.00', 'current_in_stock' => true,
            'pack_quantity' => '500.00', 'pack_unit' => 'g', 'health' => ShopHealth::Dead,
        ])->save();

    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    $form = openEditForm($product);
    expect($form->inertiaProps('alert.today'))->toBe('Now €20.00 /kg at live.nl.')
        ->and(json_encode($form->inertiaProps('alert')))->not->toContain('dead.nl');

    // And the form agrees with the answer the ranking stored.
    expect($product->refresh()->bestValueShop()?->host)->toBe('live.nl');
});

it('anchors to the shop that is cheapest now, not the one a recompute last named', function (): void {
    // `cheapest_shop_id` only moves on a recompute. Reading it here would name
    // ah.nl at €5.00 while dirk.nl already sells it for €4.00 — a target set
    // against a price the reader cannot get.
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    $first = Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1']);
    $first->forceFill(['currency' => 'EUR', 'current_price' => '5.00', 'current_in_stock' => true, 'pack_quantity' => '500.00', 'pack_unit' => 'g'])->save();

    $product->refresh()->recomputeCheapestShop();

    $second = Shop::factory()->for($product)->create(['url' => 'https://dirk.nl/p/1']);
    $second->forceFill(['currency' => 'EUR', 'current_price' => '4.00', 'current_in_stock' => true, 'pack_quantity' => '500.00', 'pack_unit' => 'g'])->save();

    $this->actingAs($user);

    // Deliberately not recomputed.
    expect(openEditForm($product)->inertiaProps('alert.today'))->toBe('Now €8.00 /kg at Dirk.');
});

it('shows a free account the current figure', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1'])
        ->forceFill([
            'currency' => 'EUR', 'current_price' => '2.00', 'current_in_stock' => true,
            'pack_quantity' => '500.00', 'pack_unit' => 'g',
        ])->save();

    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('alert.today'))->toBe('Now €4.00 /kg at Albert Heijn.');
});

it('forgets the checklist item Jev picked once the product is renamed, and keeps it otherwise', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Douwe Egberts Aroma Rood', 'tracking_idea' => TrackingIdea::CoffeeTea]);
    $this->actingAs($user);

    saveProductForm($product, ['active' => false])->assertSessionHasNoErrors();

    expect($product->fresh()?->tracking_idea)->toBe(TrackingIdea::CoffeeTea);

    saveProductForm($product, ['title' => 'Pickwick Engelse melange'])->assertSessionHasNoErrors();

    expect($product->fresh()?->tracking_idea)->toBeNull();
});

it('saves how the price shows, and offers the choice only when a price per unit exists', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    expect(openEditForm($product)->inertiaProps('pricePer'))->toBeNull();

    Shop::factory()->for($product)->create(['current_price' => '3.99', 'pack_quantity' => '400.00', 'pack_unit' => 'g']);

    expect(openEditForm($product)->inertiaProps('pricePer'))->toBe('per kilo');
    saveProductForm($product, ['price_display' => 'unit'])->assertSessionHasNoErrors();

    expect($product->fresh()?->price_display)->toBe(PriceDisplay::Unit)
        ->and(openEditForm($product)->inertiaProps('product.priceDisplay'))->toBe('unit');

    saveProductForm($product, ['price_display' => ''])->assertSessionHasNoErrors();

    expect($product->fresh()?->price_display)->toBeNull();

    saveProductForm($product, ['price_display' => 'sideways'])->assertSessionHasErrors('price_display');
});
