<?php declare(strict_types=1);

use App\Billing\PlanLimits;
use App\Enums\CategorySource;
use App\Enums\ProductCategory;
use App\Mcp\Servers\DipCatchServer;
use App\Mcp\Support\ProductPresenter;
use App\Mcp\Tools\AddShopTool;
use App\Mcp\Tools\CreateProductTool;
use App\Mcp\Tools\DeleteProductTool;
use App\Mcp\Tools\GetProductTool;
use App\Mcp\Tools\ListCategoriesTool;
use App\Mcp\Tools\ListProductsTool;
use App\Mcp\Tools\PriceHistoryTool;
use App\Mcp\Tools\RemoveShopTool;
use App\Mcp\Tools\SetCategoryTool;
use App\Mcp\Tools\SetImageTool;
use App\Mcp\Tools\SetThresholdTool;
use App\Mcp\Tools\SetTitleTool;
use App\Models\Product;
use App\Models\ProductCheapestHistory;
use App\Models\Shop;
use App\Models\User;
use App\Support\Drafts\DraftToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Mcp\Server\Attributes\Description;

it('lists only the products of the token owner', function (): void {
    $me = User::factory()->create();
    Product::factory()->create(['user_id' => $me->id, 'title' => 'Mine']);
    Product::factory()->create(['title' => 'Theirs']);

    DipCatchServer::actingAs($me)->tool(ListProductsTool::class)
        ->assertOk()
        ->assertSee('Mine')
        ->assertDontSee('Theirs');
});

it('answers for another users product exactly as for one that never existed', function (): void {
    $me = User::factory()->create();
    $theirs = Product::factory()->create();

    // "Exactly" is the whole point: a different message for a real id that
    // belongs to someone else turns the endpoint into an existence oracle.
    // The same literal on both branches: a distinct message for a real id
    // belonging to someone else would make the endpoint an existence oracle.
    DipCatchServer::actingAs($me)
        ->tool(GetProductTool::class, ['product_id' => (string) $theirs->id])
        ->assertHasErrors(['No such product.']);

    DipCatchServer::actingAs($me)
        ->tool(GetProductTool::class, ['product_id' => (string) Str::uuid()])
        ->assertHasErrors(['No such product.']);
});

it('rejects a malformed product id before it reaches the database', function (): void {
    // products.id is a native uuid column: on Postgres a non-uuid raises
    // SQLSTATE 22P02 and on sqlite it returns null, so the schema settles it.
    DipCatchServer::actingAs(User::factory()->create())
        ->tool(GetProductTool::class, ['product_id' => 'not-a-uuid'])
        ->assertHasErrors();
});

it('reads one product with its shops', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    $shop = Shop::factory()->for($product)->create(['current_price' => '3.00']);
    $product->recomputeCheapestShop();

    DipCatchServer::actingAs($me)->tool(GetProductTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertSee((string) $shop->id);
});

it('returns bundle conditions beside tracked MCP prices', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    Shop::factory()->for($product)->create([
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
    ]);
    $product->recomputeCheapestShop();

    DipCatchServer::actingAs($me)->tool(GetProductTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertSee('"cheapest_price":"2.00"')
        ->assertSee('"cheapest_single_item_price":"2.85"')
        ->assertSee('"cheapest_bundle_quantity":2')
        ->assertSee('"cheapest_bundle_total_price":"4.00"');
});

it('sets a target and refuses an empty one', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 12.5])
        ->assertOk();

    expect((float) $product->fresh()?->unit_price_target)->toBe(12.5);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id])
        ->assertHasErrors();
});

it('will not set a threshold on another users product', function (): void {
    $theirs = Product::factory()->create();
    Shop::factory()->for($theirs)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs(User::factory()->create())
        ->tool(SetThresholdTool::class, ['product_id' => (string) $theirs->id, 'unit_price_target' => 5])
        ->assertHasErrors(['No such product.']);

    expect($theirs->fresh()?->unit_price_target)->toBeNull();
});

it('removes a shop and recomputes the cheapest', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    $dear = Shop::factory()->for($product)->create(['current_price' => '9.00']);
    $cheap = Shop::factory()->for($product)->create(['current_price' => '2.00']);
    $product->recomputeCheapestShop();

    expect($product->fresh()?->cheapest_shop_id)->toBe($cheap->id);

    DipCatchServer::actingAs($me)->tool(RemoveShopTool::class, ['shop_id' => (string) $cheap->id])->assertOk();

    expect(Shop::query()->find($cheap->id))->toBeNull()
        ->and($product->fresh()?->cheapest_shop_id)->toBe($dear->id);
});

it('will not remove a shop belonging to another user', function (): void {
    $theirs = Shop::factory()->for(Product::factory()->create())->create();

    DipCatchServer::actingAs(User::factory()->create())
        ->tool(RemoveShopTool::class, ['shop_id' => (string) $theirs->id])
        ->assertHasErrors();

    expect(Shop::query()->find($theirs->id))->not->toBeNull();
});

it('deletes only the owners product', function (): void {
    $me = User::factory()->create();
    $mine = Product::factory()->create(['user_id' => $me->id]);
    $theirs = Product::factory()->create();

    DipCatchServer::actingAs($me)->tool(DeleteProductTool::class, ['product_id' => (string) $theirs->id])->assertHasErrors();
    DipCatchServer::actingAs($me)->tool(DeleteProductTool::class, ['product_id' => (string) $mine->id])->assertOk();

    expect(Product::query()->find($mine->id))->toBeNull()
        ->and(Product::query()->find($theirs->id))->not->toBeNull();
});

it('returns price history for the owners product', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    Shop::factory()->for($product)->create(['current_price' => '4.00']);
    $product->recomputeCheapestShop();

    DipCatchServer::actingAs($me)->tool(PriceHistoryTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertSee('segments');
});

it('refuses to create a product past the plan limit, and writes nothing', function (): void {
    $me = User::factory()->create();
    $limit = (int) app(PlanLimits::class)->remainingProducts($me);
    Product::factory()->count($limit)->create(['user_id' => $me->id]);

    $draft = DraftToken::issue(
        $me,
        ['title' => 'Coffee', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true],
        'https://ah.nl/p/x',
        'ah',
        variantKey: null,
    );

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true])
        ->assertHasErrors()
        ->assertSee('This account has reached the product limit of its plan')
        // OpenAI's directory does not allow a tool to promote an upgrade.
        ->assertDontSee('Upgrade');

    expect($me->products()->count())->toBe($limit);
});

it('names the shop limit without promoting an upgrade', function (): void {
    config()->set('plans.free.max_shops_per_product', 1);

    $me = User::factory()->create();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create();

    $draft = DraftToken::issue(
        $me,
        ['title' => 'Coffee', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true],
        'https://ah.nl/p/x',
        'ah',
        variantKey: null,
        productId: (string) $product->id,
    );

    DipCatchServer::actingAs($me)
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'draft' => $draft, 'confirm' => true])
        ->assertHasErrors()
        ->assertSee('This product has reached the shop limit')
        ->assertDontSee('Upgrade');

    expect($product->shops()->count())->toBe(1);
});

it('creates the product when a valid draft is confirmed', function (): void {
    $me = User::factory()->create();

    $draft = DraftToken::issue(
        $me,
        ['title' => 'Coffee 500 g', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true],
        'https://ah.nl/p/coffee',
        'ah',
        variantKey: null,
    );

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true])
        ->assertOk()
        ->assertSee('Coffee 500 g');

    expect($me->products()->count())->toBe(1)
        ->and($me->products()->first()?->shops()->count())->toBe(1);
});

it('refuses an unreadable draft rather than writing an old price', function (): void {
    DipCatchServer::actingAs(User::factory()->create())
        ->tool(CreateProductTool::class, ['draft' => 'not-a-real-token', 'confirm' => true])
        ->assertHasErrors();
});

it('will not add a shop to another users product', function (): void {
    $theirs = Product::factory()->create();

    DipCatchServer::actingAs(User::factory()->create())
        ->tool(AddShopTool::class, ['product_id' => (string) $theirs->id, 'url' => 'https://ah.nl/p/x'])
        ->assertHasErrors();

    expect($theirs->shops()->count())->toBe(0);
});

it('still accepts a draft inside its window', function (): void {
    $me = User::factory()->create();

    $draft = DraftToken::issue(
        $me,
        ['title' => 'Coffee', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true],
        'https://ah.nl/p/coffee',
        'ah',
        variantKey: null,
    );

    $this->travel(14)->minutes();

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true])
        ->assertOk();

    expect($me->products()->count())->toBe(1);
});

it('will not let one account spend a draft issued to another', function (): void {
    // The token records that a particular user approved what they were shown.
    // Without the binding it is a bearer credential for whoever holds it.
    $issuer = User::factory()->create();

    $draft = DraftToken::issue(
        $issuer,
        ['title' => 'Coffee', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true],
        'https://ah.nl/p/coffee',
        'ah',
        variantKey: null,
    );

    $other = User::factory()->create();

    DipCatchServer::actingAs($other)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true])
        ->assertHasErrors();

    expect($other->products()->count())->toBe(0)
        ->and($issuer->products()->count())->toBe(0);
});

it('sets the unit price target on a free account, with no Pro caveat', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'unit_price_target' => null]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 6.5])
        ->assertOk()
        ->assertDontSee('Pro feature')
        ->assertDontSee('upgrade');

    expect((float) $product->fresh()?->unit_price_target)->toBe(6.5);
});

it('keeps a unit price target to four decimals, cut rather than rounded up', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'unit_price_target' => null]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    // A nappy at a cent and a quarter: two decimals would have stored 0.01.
    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 0.01259])
        ->assertOk();

    expect((string) $product->fresh()?->unit_price_target)->toBe('0.0125');
});

it('cuts a unit price target without rounding it up first', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'unit_price_target' => null]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 0.012599999999])
        ->assertOk();

    expect((string) $product->fresh()?->unit_price_target)->toBe('0.0125');
});

it('refuses a unit price target below the smallest one the column keeps', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'unit_price_target' => null]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 0.00005])
        ->assertHasErrors();

    expect($product->fresh()?->unit_price_target)->toBeNull();
});

it('sets the unit price target without a caveat for a Pro account', function (): void {
    $me = User::factory()->create();
    subscribeUser($me);
    $product = Product::factory()->create(['user_id' => $me->id, 'unit_price_target' => null]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 6.5])
        ->assertOk()
        ->assertDontSee('Pro feature');

    expect((float) $product->fresh()?->unit_price_target)->toBe(6.5);
});

it('set_threshold changing the unit price target clears a stale latch', function (): void {
    $me = User::factory()->create();
    subscribeUser($me);
    $product = Product::factory()->create([
        'user_id' => $me->id,
        'unit_price_target' => '5.50',
        'unit_price_notified' => '5.38',
        'unit_price_notified_at' => now(),
    ]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 6.0])
        ->assertOk();

    $fresh = $product->fresh();

    expect((float) $fresh?->unit_price_target)->toBe(6.0)
        ->and($fresh?->unit_price_notified)->toBeNull()
        ->and($fresh?->unit_price_notified_at)->toBeNull();
});

it('leaves the old drop columns alone, as a way back until they are dropped', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create([
        'user_id' => $me->id,
        'drop_threshold_pct' => '10.00',
        'drop_threshold_abs' => null,
    ]);
    Shop::factory()->for($product)->create(['pack_quantity' => '500.00', 'pack_unit' => 'g']);

    DipCatchServer::actingAs($me)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 4.25])
        ->assertOk();

    $fresh = $product->fresh();

    expect((float) $fresh?->drop_threshold_pct)->toBe(10.0)
        ->and($fresh?->drop_threshold_abs)->toBeNull()
        ->and((float) $fresh?->unit_price_target)->toBe(4.25);
});

it('says whether the cheapest shop can actually be bought', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['current_price' => '9.00', 'currency' => 'EUR', 'current_in_stock' => true]);
    Shop::factory()->for($product)->create(['current_price' => '4.00', 'currency' => 'EUR', 'current_in_stock' => null]);

    $product->recomputeCheapestShop();

    DipCatchServer::actingAs($me)->tool(ListProductsTool::class)
        ->assertOk()
        ->assertSee('"cheapest_stock":"unknown"');
});

it('returns a price segment that started before the plan window and is still open', function (): void {
    // A free account reads 90 days. A price that has not moved for over a
    // year is one open segment starting outside that window, so the shared
    // scope must keep it. This tool already matched on overlap before the
    // scope existed; the case guards the refactor, not a fix.
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => null,
        'cheapest_price' => '85.00',
        'started_at' => now()->subDays(400),
        'ended_at' => null,
    ]);

    DipCatchServer::actingAs($me)
        ->tool(PriceHistoryTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('segments', 1)
            ->where('segments.0.price', '85.00')
            ->etc());
});

it('omits a segment that both started and ended before the plan window', function (): void {
    // The overlap fix must not widen the window into "return everything".
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => null,
        'cheapest_price' => '999.99',
        'started_at' => now()->subDays(400),
        'ended_at' => now()->subDays(300),
    ]);

    DipCatchServer::actingAs($me)
        ->tool(PriceHistoryTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('segments', 0)
            ->etc());
});

it('returns a segment that started before the plan window and ended inside it', function (): void {
    // Only `ended_at >= $windowStart` can match this shape. Without that
    // clause the chart starts at the change instead of showing the level the
    // price dropped from.
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => null,
        'cheapest_price' => '120.00',
        'started_at' => now()->subDays(300),
        'ended_at' => now()->subDays(20),
    ]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => null,
        'cheapest_price' => '85.00',
        'started_at' => now()->subDays(20),
        'ended_at' => null,
    ]);

    DipCatchServer::actingAs($me)
        ->tool(PriceHistoryTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('segments', 2)
            ->where('segments.0.price', '120.00')
            ->where('segments.1.price', '85.00')
            ->etc());
});

it('returns history older than the free window to a pro account', function (): void {
    // Pro reads an unlimited window, which reaches the scope as a null
    // cutoff. The scope no-ops there, so the guard that drops a closed
    // segment on free must not drop it here.
    $me = User::factory()->create();
    subscribeUser($me, 'active');
    $product = Product::factory()->create(['user_id' => $me->id]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => null,
        'cheapest_price' => '999.99',
        'started_at' => now()->subDays(400),
        'ended_at' => now()->subDays(300),
    ]);

    DipCatchServer::actingAs($me)
        ->tool(PriceHistoryTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertSee('999.99');
});

it('renames a product without touching its prices or shops', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Barebells Cookies & Cream - 12 x 55 g kopen']);
    $shop = Shop::factory()->for($product)->create();

    $response = DipCatchServer::actingAs($user)
        ->tool(SetTitleTool::class, [
            'product_id' => (string) $product->id,
            'title' => 'Barebells Protein Bar Cookies & Cream 12 x 55 g',
        ]);

    $response->assertOk();

    $product->refresh();

    expect($product->title)->toBe('Barebells Protein Bar Cookies & Cream 12 x 55 g')
        // The point of the tool: a rename that keeps the history a delete and
        // recreate would have thrown away.
        ->and($product->shops()->pluck('id')->all())->toBe([$shop->id]);
});

it('stores the new name exactly as it was given', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Old name']);
    Shop::factory()->for($product)->create(['url' => 'https://bio-markt.nl/p/1']);

    // Correcting a name the automatic cleanup got wrong is what this tool is
    // for, so it must not run that cleanup over the correction.
    DipCatchServer::actingAs($user)
        ->tool(SetTitleTool::class, [
            'product_id' => (string) $product->id,
            'title' => 'Melk - Bio',
        ])->assertOk();

    expect($product->refresh()->title)->toBe('Melk - Bio');
});

it('refuses a title with nothing in it', function (): void {
    // Caught by the validator's own "required" rule, before the body runs.
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Kept']);

    DipCatchServer::actingAs($user)
        ->tool(SetTitleTool::class, ['product_id' => (string) $product->id, 'title' => '   '])
        ->assertHasErrors();

    expect($product->refresh()->title)->toBe('Kept');
});

it('will not rename another account\'s product', function (): void {
    $theirs = Product::factory()->create(['title' => 'Theirs']);

    DipCatchServer::actingAs(User::factory()->create())
        ->tool(SetTitleTool::class, ['product_id' => (string) $theirs->id, 'title' => 'Mine now'])
        ->assertHasErrors();

    expect($theirs->refresh()->title)->toBe('Theirs');
});

it('lists every department with its categories', function (): void {
    DipCatchServer::actingAs(User::factory()->create())
        ->tool(ListCategoriesTool::class)
        ->assertOk()
        ->assertSee('food.coffee_tea')
        ->assertSee('Coffee & tea')
        ->assertSee('other.other');
});

it('carries the category, its label and its department on a product, null when unset', function (): void {
    $me = User::factory()->create();
    $sorted = Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $me->id, 'title' => 'Sorted']);
    Product::factory()->create(['user_id' => $me->id, 'title' => 'Unsorted']);

    DipCatchServer::actingAs($me)->tool(ListProductsTool::class)
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('products.0.category', 'food.coffee_tea')
            ->where('products.0.category_label', 'Coffee & tea')
            ->where('products.0.department', 'food')
            ->where('products.1.category', null)
            ->where('products.1.category_label', null)
            ->where('products.1.department', null)
            ->etc());

    DipCatchServer::actingAs($me)->tool(GetProductTool::class, ['product_id' => (string) $sorted->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json->where('category', 'food.coffee_tea')->etc());
});

it('filters the product list by a category or a whole department, and errors on an unknown key', function (): void {
    $me = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $me->id, 'title' => 'Aroma Rood']);
    Product::factory()->categorised(ProductCategory::Frozen)->create(['user_id' => $me->id, 'title' => 'Frozen peas']);
    Product::factory()->categorised(ProductCategory::PetFood)->create(['user_id' => $me->id, 'title' => 'Kitten kibble']);

    DipCatchServer::actingAs($me)->tool(ListProductsTool::class, ['category' => 'food.coffee_tea'])
        ->assertOk()
        ->assertSee('Aroma Rood')
        ->assertDontSee('Frozen peas')
        ->assertDontSee('Kitten kibble');

    DipCatchServer::actingAs($me)->tool(ListProductsTool::class, ['category' => 'food'])
        ->assertOk()
        ->assertSee('Aroma Rood')
        ->assertSee('Frozen peas')
        ->assertDontSee('Kitten kibble');

    DipCatchServer::actingAs($me)->tool(ListProductsTool::class, ['category' => 'unicorns'])
        ->assertHasErrors(['No such category.']);
});

it('stores a category passed on create as the users own choice', function (): void {
    $me = User::factory()->create();
    $draft = DraftToken::issue($me, ['title' => 'Coffee 500 g', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true], 'https://ah.nl/p/coffee', 'ah', variantKey: null);

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true, 'category' => 'food.coffee_tea'])
        ->assertOk()
        ->assertSee('food.coffee_tea');

    $product = $me->products()->sole();

    expect($product->category)->toBe(ProductCategory::CoffeeTea)
        ->and($product->category_set_by)->toBe(CategorySource::User);
});

it('sends nothing to the categoriser when the created product already carries a category', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake();
    $me = User::factory()->create(['auto_categories' => true]);
    subscribeUser($me);
    $draft = DraftToken::issue($me, ['title' => 'Coffee 500 g', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true], 'https://ah.nl/p/coffee', 'ah', variantKey: null);

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true, 'category' => 'food.coffee_tea'])
        ->assertOk();

    app()->terminate();

    Http::assertNothingSent();
});

it('rejects a category key the taxonomy does not know on create', function (): void {
    $me = User::factory()->create();
    $draft = DraftToken::issue($me, ['title' => 'Coffee 500 g', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true], 'https://ah.nl/p/coffee', 'ah', variantKey: null);

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true, 'category' => 'food.unicorns'])
        ->assertHasErrors();

    expect($me->products()->count())->toBe(0);
});

it('files a product under a category, and records that a person chose it', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['category' => null, 'category_set_by' => null]);
    $shop = Shop::factory()->for($product)->create();

    DipCatchServer::actingAs($user)
        ->tool(SetCategoryTool::class, [
            'product_id' => (string) $product->id,
            'category' => 'food.snacks_sweets',
        ])->assertOk();

    $product->refresh();

    expect($product->category)->toBe(ProductCategory::SnacksSweets)
        // Automatic categorisation only writes where this is null, so the
        // choice made here has to survive the next sweep.
        ->and($product->category_set_by)->toBe(CategorySource::User)
        ->and($product->shops()->pluck('id')->all())->toBe([$shop->id]);
});

it('drops a pending suggestion when a category is chosen or cleared', function (?string $category): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['suggested_category' => ProductCategory::SnacksSweets]);

    DipCatchServer::actingAs($user)
        ->tool(SetCategoryTool::class, ['product_id' => (string) $product->id, 'category' => $category])
        ->assertOk();

    expect($product->refresh()->suggested_category)->toBeNull();
})->with(['chosen' => ['food.snacks_sweets'], 'cleared' => [null]]);

it('clears a category, and a clear is a choice too', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create([
        'category' => ProductCategory::SnacksSweets,
        'category_set_by' => CategorySource::Auto,
    ]);

    DipCatchServer::actingAs($user)
        ->tool(SetCategoryTool::class, ['product_id' => (string) $product->id, 'category' => null])
        ->assertOk();

    $product->refresh();

    expect($product->category)->toBeNull()
        ->and($product->category_set_by)->toBe(CategorySource::User);
});

it('refuses a department key, and says a department is the mistake', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['category' => null]);

    // A live session sent "food" and got "The selected category is invalid",
    // which tells a caller nothing about why, so it retries the same shape.
    DipCatchServer::actingAs($user)
        ->tool(SetCategoryTool::class, ['product_id' => (string) $product->id, 'category' => 'food'])
        ->assertHasErrors()
        ->assertSee('A department key like')
        ->assertSee('food.snacks_sweets');

    expect($product->refresh()->category)->toBeNull();
});

it('will not categorise another account\'s product', function (): void {
    $theirs = Product::factory()->create(['category' => null]);

    DipCatchServer::actingAs(User::factory()->create())
        ->tool(SetCategoryTool::class, ['product_id' => (string) $theirs->id, 'category' => 'food.snacks_sweets'])
        ->assertHasErrors();

    expect($theirs->refresh()->category)->toBeNull();
});

it('shows the picture the named shop reported', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['image_url' => null]);
    $shop = Shop::factory()->for($product)->create(['image_url' => 'https://shop.example.com/bar.jpg']);

    DipCatchServer::actingAs($user)
        ->tool(SetImageTool::class, ['product_id' => (string) $product->id, 'shop_id' => (string) $shop->id])
        ->assertOk();

    expect($product->refresh()->image_url)->toBe('https://shop.example.com/bar.jpg');
});

it('takes no image address from the caller, only a shop', function (): void {
    // The whole point: a picture read off a product page is content the shop
    // controls, so the caller names a shop it already tracks and the server
    // reads that shop's own stored image.
    $properties = data_get(app(SetImageTool::class)->toArray(), 'inputSchema.properties');

    expect($properties)->toBeArray()
        ->and(array_keys((array) $properties))->toBe(['product_id', 'shop_id']);
});

it('refuses a shop that belongs to another product of the same user', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['image_url' => null]);
    $other = Product::factory()->for($user)->create();
    $elsewhere = Shop::factory()->for($other)->create(['image_url' => 'https://shop.example.com/other.jpg']);

    // Same owner, wrong product: that picture is of a different thing.
    DipCatchServer::actingAs($user)
        ->tool(SetImageTool::class, ['product_id' => (string) $product->id, 'shop_id' => (string) $elsewhere->id])
        ->assertHasErrors();

    expect($product->refresh()->image_url)->toBeNull();
});

it('says so when the chosen shop has no picture yet', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['image_url' => 'https://shop.example.com/kept.jpg']);
    $shop = Shop::factory()->for($product)->create(['image_url' => null]);

    DipCatchServer::actingAs($user)
        ->tool(SetImageTool::class, ['product_id' => (string) $product->id, 'shop_id' => (string) $shop->id])
        ->assertHasErrors();

    expect($product->refresh()->image_url)->toBe('https://shop.example.com/kept.jpg');
});

it('will not take a picture for another account\'s product', function (): void {
    $theirs = Product::factory()->create(['image_url' => null]);
    $shop = Shop::factory()->for($theirs)->create(['image_url' => 'https://shop.example.com/theirs.jpg']);

    DipCatchServer::actingAs(User::factory()->create())
        ->tool(SetImageTool::class, ['product_id' => (string) $theirs->id, 'shop_id' => (string) $shop->id])
        ->assertHasErrors();

    expect($theirs->refresh()->image_url)->toBeNull();
});

it('tells a caller which shops can supply a picture', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->for($product)->create(['image_url' => 'https://shop.example.com/has.jpg']);
    Shop::factory()->for($product)->create(['image_url' => null]);

    $response = DipCatchServer::actingAs($user)
        ->tool(GetProductTool::class, ['product_id' => (string) $product->id]);

    $response->assertOk()->assertSee('"has_image":true')->assertSee('"has_image":false');
});

it('carries a title given on the draft call through to the product', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(jsonLdPage('9.99', 'EUR', 'Page Title 500 g'), 200, ['Content-Type' => 'text/html']),
    ]);

    $user = User::factory()->create();

    // It was read, accepted and dropped: the draft carried the page's title
    // and the confirm had nothing to use, so the parameter looked like it
    // worked and the product got the page's name.
    $draft = DipCatchServer::actingAs($user)
        ->tool(CreateProductTool::class, ['url' => 'https://shop.example.com/p/1', 'title' => 'My own name']);

    $draft->assertOk();

    $token = null;

    $draft->assertStructuredContent(function (AssertableJson $json) use (&$token): void {
        $token = $json->toArray()['draft'] ?? null;
        $json->etc();
    });

    expect($token)->toBeString();

    DipCatchServer::actingAs($user)
        ->tool(CreateProductTool::class, ['draft' => $token, 'confirm' => true])
        ->assertOk();

    expect(Product::query()->where('user_id', $user->id)->value('title'))->toBe('My own name');
});

it('says which shops a per-unit target cannot reach', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->count(2)->for($product)->create(['pack_quantity' => 840, 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create([
        'url' => 'https://ah.nl/p/1',
        'pack_quantity' => 30,
        'pack_unit' => 'piece',
    ]);

    // Accepted with no warning before this: the alert structurally watched
    // two of three shops and the user saw a threshold that looked set.
    DipCatchServer::actingAs($user)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 7.0])
        ->assertOk()
        ->assertSee('2 of 3 shops report grams')
        ->assertSee('ah.nl')
        ->assertSee('never reaches it');
});

it('says nothing about units when every shop agrees', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->count(2)->for($product)->create(['pack_quantity' => 840, 'pack_unit' => 'g']);

    DipCatchServer::actingAs($user)
        ->tool(SetThresholdTool::class, ['product_id' => (string) $product->id, 'unit_price_target' => 7.0])
        ->assertOk()
        ->assertDontSee('never reaches');
});

it('says at preview time when the pack differs from the shops already tracked', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/2' => Http::response(jsonLdPage('1.99', 'EUR', 'Twix Minis 227 g'), 200, ['Content-Type' => 'text/html']),
    ]);

    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create(['pack_quantity' => 333, 'pack_unit' => 'g']);

    // A 227 g bag on a 333 g product reads as a cheaper price rather than a
    // smaller bag, and a caller that does not compare the numbers itself has
    // nothing to show the user.
    DipCatchServer::actingAs($user)
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'url' => 'https://shop.example.com/p/2'])
        ->assertOk()
        ->assertSee('This page sells 227 g')
        ->assertSee('already on this product sell 333 g')
        ->assertSee('a different pack, not a cheaper price');
});

it('says nothing when the pack matches', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/3' => Http::response(jsonLdPage('2.49', 'EUR', 'Twix Minis 333 g'), 200, ['Content-Type' => 'text/html']),
    ]);

    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create(['pack_quantity' => 333, 'pack_unit' => 'g']);

    DipCatchServer::actingAs($user)
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'url' => 'https://shop.example.com/p/3'])
        ->assertOk()
        ->assertDontSee('different pack');
});

it('says nothing when the product already holds a mixture', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/4' => Http::response(jsonLdPage('1.99', 'EUR', 'Twix Minis 227 g'), 200, ['Content-Type' => 'text/html']),
    ]);

    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create(['pack_quantity' => 333, 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['pack_quantity' => 240, 'pack_unit' => 'g']);

    // The caller can see the mixture in get_product; repeating it here would
    // fire on every further shop and stop being read.
    DipCatchServer::actingAs($user)
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'url' => 'https://shop.example.com/p/4'])
        ->assertOk()
        ->assertDontSee('different pack');
});

it('says which reader produced each price', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->for($product)->create(['url' => 'https://www.ah.nl/producten/product/wi1', 'adapter_key' => 'ah-api']);
    // The same host has two readers, and they do not see the same things: a
    // price quietly read from the daily dataset carries no promotion, looks
    // entirely plausible, and nothing about the row said so.
    Shop::factory()->for($product)->create(['url' => 'https://www.ah.nl/producten/product/wi2', 'adapter_key' => 'checkjebon']);

    DipCatchServer::actingAs($user)
        ->tool(GetProductTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertSee('"read_by":"ah-api"')
        ->assertSee('"read_by":"checkjebon"');
});

it('says what each shop resolves to per unit, and why when it cannot', function (): void {
    // A shop outside the unit comparison is never silently absent from the
    // payload: it keeps its price and carries the one reason a caller can act
    // on. An inherited size is marked so it does not read like a stated one.
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    foreach ([
        ['host' => 'ah.nl', 'price' => '22.00', 'quantity' => '660.00', 'unit' => 'g'],
        ['host' => 'jumbo.com', 'price' => '23.00', 'quantity' => '660.00', 'unit' => 'g'],
        ['host' => 'fitnesscandy.nl', 'price' => '18.00', 'quantity' => '12.00', 'unit' => 'piece'],
        ['host' => 'barebells.nl', 'price' => '21.00', 'quantity' => null, 'unit' => null],
    ] as $row) {
        Shop::factory()->for($product)->create(['url' => 'https://' . $row['host'] . '/p/1'])
            ->forceFill([
                'currency' => 'EUR',
                'current_price' => $row['price'],
                'current_in_stock' => true,
                'pack_quantity' => $row['quantity'],
                'pack_unit' => $row['unit'],
            ])->save();
    }

    $product->refresh()->recomputeCheapestShop();

    DipCatchServer::actingAs($user)
        ->tool(GetProductTool::class, ['product_id' => (string) $product->id])
        ->assertOk()
        ->assertSee('"comparison_unit":"g"')
        ->assertSee('"pack_size_provenance":"stated"')
        ->assertSee('"pack_size_provenance":"inferred"')
        ->assertSee('Sold by the piece')
        ->assertSee('"is_best_value":true');
});

it('flags the same winner on the shop row as in the product header', function (): void {
    // Both readings sit in one payload, so they have to agree. The header was
    // resolved live while the row still read a column only a recompute writes,
    // and every row came back false while the header named a winner.
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    foreach ([
        ['host' => 'dirk.nl', 'price' => '2.55', 'quantity' => '240.00'],
        ['host' => 'jumbo.com', 'price' => '6.15', 'quantity' => '840.00'],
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

    // Deliberately not recomputed: a caller reading a product between price
    // checks must still get one consistent answer.
    $payload = app(ProductPresenter::class)->detail($product->refresh());

    $shops = is_array($payload['shops']) ? $payload['shops'] : [];
    $flagged = collect($shops)->firstWhere('is_best_value', true);

    expect($payload['best_value_shop_id'])->not->toBeNull()
        ->and($flagged)->not->toBeNull()
        ->and($flagged['shop_id'])->toBe($payload['best_value_shop_id'])
        ->and($flagged['host'])->toBe('jumbo.com');
});

it('tells a caller that a dear shop is still worth adding', function (): void {
    // An agent reading only the tool descriptions will reasonably skip a shop
    // priced well above the field — every surrounding concept is comparison.
    // That reasoning costs real coverage: the point of tracking is to catch a
    // future promotion, and the shop nobody watches is the one that runs it.
    $description = new ReflectionClass(AddShopTool::class)
        ->getAttributes(Description::class)[0]->newInstance()->value;

    expect($description)->toContain('even when its price is high today')
        ->and($description)->toContain('catching a later drop');
});

it('says in the description that keep_as_link saves in a single call', function (): void {
    // OpenAI scans every description against what the tool does. This one said
    // that a call without a draft stores nothing, while this mode does.
    $description = new ReflectionClass(AddShopTool::class)
        ->getAttributes(Description::class)[0]->newInstance()->value;

    expect($description)->toContain('With `keep_as_link: true` a single call saves the link right away');
});

it('declares that a category can be null, since null is what clears it', function (): void {
    expect(data_get(app(SetCategoryTool::class)->toArray(), 'inputSchema.properties.category.type'))
        ->toEqualCanonicalizing(['string', 'null']);
});

it('picks the variant matching the product pack and says which others the page sells', function (): void {
    $offer = static fn (string $size, string $price, string $sku): array => [
        '@type' => 'Offer', 'name' => 'Iams Adult met verse kip - ' . $size, 'price' => $price, 'priceCurrency' => 'EUR', 'sku' => $sku,
    ];

    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/iams-kip.html' => Http::response(withJsonLd(json_encode([
            '@type' => 'Product',
            'name' => 'Iams Adult met verse kip',
            'offers' => [$offer('3 kg', '15.89', 'kip-3'), $offer('10 kg', '24.97', 'kip-10')],
        ], JSON_THROW_ON_ERROR)), 200, ['Content-Type' => 'text/html']),
    ]);

    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create(['pack_quantity' => 10000, 'pack_unit' => 'g']);

    $draft = null;

    DipCatchServer::actingAs($user)
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'url' => 'https://shop.example.com/iams-kip.html'])
        ->assertOk()
        ->assertSee('24.97')
        ->assertSee('matching the pack size already on this product')
        ->assertSee('"variant_key":"kip-3"')
        // The picked one is not an "other" variant.
        ->assertDontSee('"variant_key":"kip-10"')
        ->assertStructuredContent(function (AssertableJson $json) use (&$draft): void {
            $json->where('draft', function (mixed $value) use (&$draft): bool {
                $draft = $value;

                return is_string($value);
            })->etc();
        });

    DipCatchServer::actingAs($user)
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'draft' => $draft, 'confirm' => true])
        ->assertOk();

    expect($product->shops()->where('variant_key', 'kip-10')->exists())->toBeTrue();
});

it('spends a draft on its first confirm, so a replay writes nothing', function (): void {
    $me = User::factory()->create();
    $draft = DraftToken::issue($me, ['title' => 'Coffee 500 g', 'price' => '2.00', 'currency' => 'EUR', 'in_stock' => true], 'https://ah.nl/p/coffee', 'ah', variantKey: null);

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true])
        ->assertOk();

    DipCatchServer::actingAs($me)
        ->tool(CreateProductTool::class, ['draft' => $draft, 'confirm' => true])
        ->assertHasErrors()
        ->assertSee('already used');

    expect($me->products()->count())->toBe(1);
});
