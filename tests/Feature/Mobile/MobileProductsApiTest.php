<?php declare(strict_types=1);

use App\Enums\ConsumerPriceIssue;
use App\Enums\PackExclusion;
use App\Enums\ProbeFailure;
use App\Enums\ProductCategory;
use App\Enums\ShopKind;
use App\Models\PriceCheck;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\ProductCheapestHistory;
use App\Models\Shop;
use App\Models\User;
use App\Support\BundlePriceLabel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;

/**
 * The product half of the API of the DipCatch app. Installed apps keep the
 * shapes they were built for, so a key here may be added and never removed.
 */
beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
});

/**
 * A 400 g pack at ah.nl for €3.99, and the same pack at jumbo.com for €4.49.
 *
 * @param  array<model-property<Product>, mixed>  $attributes
 */
function mobileProduct(User $user, array $attributes = []): Product
{
    $product = Product::factory()->for($user)->create(['title' => 'Pizza', 'currency' => 'EUR', 'image_url' => 'https://cdn.example.com/pizza.jpg', ...$attributes]);
    mobileShop($product, 'ah.nl', '3.99');
    mobileShop($product, 'jumbo.com', '4.49');
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

/**
 * @param  array<model-property<Shop>, mixed>  $attributes
 */
function mobileShop(Product $product, string $host, string $price, array $attributes = []): Shop
{
    return Shop::factory()->for($product)->create([
        'url' => "https://{$host}/p/" . fake()->uuid(),
        'currency' => 'EUR',
        'current_price' => $price,
        'pack_quantity' => '400.00',
        'pack_unit' => 'g',
        ...$attributes,
    ]);
}

test('the list gives every own product by title, in the shape installed apps read', function (): void {
    $me = mobileUser();
    $pizza = mobileProduct($me);
    mobileProduct($me, ['title' => 'Apples']);
    mobileProduct(User::factory()->create(), ['title' => 'Not mine']);

    $this->getJson('/api/mobile/v1/products')
        ->assertOk()
        ->assertJsonCount(2, 'products')
        ->assertJsonPath('products.0.title', 'Apples')
        ->assertJsonPath('products.1', [
            'id' => $pizza->id,
            'title' => 'Pizza',
            'image_url' => 'https://cdn.example.com/pizza.jpg',
            'currency' => 'EUR',
            'price_text' => '€3.99',
            'price_note' => '400 g · €9.98 /kg',
            'best_shop' => ['id' => $pizza->shops->firstWhere('host', 'ah.nl')?->id, 'name' => 'Albert Heijn', 'host' => 'ah.nl'],
            'in_stock' => true,
            'drop_percent' => null,
            'below_regular_percent' => null,
            'shop_count' => 2,
            'paused' => false,
            'on_shopping_list' => false,
            'has_target' => false,
            'updated_at' => $pizza->updated_at?->toIso8601ZuluString(),
        ]);
});

test('the detail adds the shops and the alert to the summary', function (): void {
    $me = mobileUser();
    $product = mobileProduct($me);
    [$ah, $jumbo] = [$product->shops->firstWhere('host', 'ah.nl'), $product->shops->firstWhere('host', 'jumbo.com')];
    assert($ah instanceof Shop && $jumbo instanceof Shop);

    $summary = $this->getJson('/api/mobile/v1/products')->json('products.0');
    $detail = $this->getJson("/api/mobile/v1/products/{$product->id}")->assertOk()->json('product');
    assert(is_array($summary) && is_array($detail));

    expect(array_diff_key($detail, ['shops' => true, 'alert' => true]))->toBe($summary)
        ->and($detail['shops'])->toHaveCount(2)
        ->and($detail['shops'][0])->toBe([
            'id' => $ah->id,
            'name' => 'Albert Heijn',
            'host' => 'ah.nl',
            'price_text' => '€3.99',
            'unit_price_text' => '€9.98 /kg',
            'pack_text' => '400 g',
            'size_estimated' => false,
            'bundle_text' => null,
            'stock' => 'in_stock',
            'is_best_value' => true,
            'is_lowest' => true,
            'kind' => 'tracked',
            'note' => null,
            'open_url' => $ah->url,
            'last_checked_at' => $ah->last_checked_at?->toIso8601ZuluString(),
        ])
        ->and($detail['alert'])->toBe([
            'rules' => [
                ['text' => '15% drop (default)', 'is_target' => false, 'note' => null],
                ['text' => '€3.00 drop (default)', 'is_target' => false, 'note' => null],
            ],
            'form' => [
                'kind' => null,
                'target' => null,
                'target_shop_id' => null,
                'unit' => 'g',
                'unit_label' => '/kg',
                'pack_shops' => [
                    ['id' => $ah->id, 'name' => 'Albert Heijn', 'price_text' => '€3.99'],
                    ['id' => $jumbo->id, 'name' => 'Jumbo', 'price_text' => '€4.49'],
                ],
            ],
        ]);
});

test('an unknown id and someone elses product answer the same', function (string $method, string $path): void {
    mobileUser();
    $theirs = mobileProduct(User::factory()->create());
    $shop = $theirs->shops->firstOrFail();
    $body = ['title' => 'Mine now', 'kind' => 'pack', 'value' => '1.00', 'shop_id' => $shop->id, 'url' => 'https://shop.example.com/p/1', 'draft' => 'x'];

    foreach ([$theirs->id, fake()->uuid()] as $id) {
        $this->json($method, '/api/mobile/v1/products/' . $id . str_replace('{shop}', (string) $shop->id, $path), $body)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found')
            ->assertJsonStructure(['error' => ['code', 'message', 'actions', 'details']]);
    }

    expect($theirs->fresh()?->title)->toBe('Pizza')
        ->and($theirs->fresh()?->unit_price_target)->toBeNull()
        ->and($theirs->shops()->count())->toBe(2);
})->with([
    'read' => ['GET', ''],
    'history' => ['GET', '/history'],
    'change' => ['PATCH', ''],
    'delete' => ['DELETE', ''],
    'set the alert' => ['PUT', '/alert'],
    'clear the alert' => ['DELETE', '/alert'],
    'preview a shop' => ['POST', '/shops/preview'],
    'add a shop' => ['POST', '/shops'],
    'remove a shop' => ['DELETE', '/shops/{shop}'],
]);

test('an id that is no uuid is not found', function (): void {
    mobileUser();

    $this->getJson('/api/mobile/v1/products/1')->assertNotFound();
});

test('the list asks as many queries for ten products as for one', function (): void {
    $queriesFor = function (int $count): int {
        $me = mobileUser();

        foreach (range(1, $count) as $index) {
            $product = mobileProduct($me, ['title' => "Pizza {$index}", 'last_notified_price' => '3.99']);
            PriceDropEvent::factory()->for($product)->create();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/mobile/v1/products')->assertOk()->assertJsonCount($count, 'products');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($queriesFor(10))->toBe($queriesFor(1));
});

test('packs of different sizes lead with the price per unit, and name the pack', function (): void {
    $me = mobileUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);
    mobileShop($product, 'ah.nl', '2.00', ['pack_quantity' => '100.00']);
    mobileShop($product, 'jumbo.com', '9.00', ['pack_quantity' => '900.00']);

    $this->getJson("/api/mobile/v1/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('product.price_text', '€10.00 /kg')
        ->assertJsonPath('product.price_note', '€9.00 for 900 g')
        ->assertJsonPath('product.best_shop.host', 'jumbo.com')
        ->assertJsonPath('product.shops.0.is_best_value', true)
        ->assertJsonPath('product.shops.0.is_lowest', false)
        ->assertJsonPath('product.shops.1.is_lowest', true);
});

test('a running bundle says what it is and how far it is under the regular price', function (): void {
    $me = mobileUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);
    mobileShop($product, 'ah.nl', '2.00', ['pack_quantity' => '100.00']);
    mobileShop($product, 'jumbo.com', '9.00', ['pack_quantity' => '900.00', 'single_item_price' => '12.00', 'bundle_quantity' => 2, 'bundle_total_price' => '18.00']);

    $this->getJson("/api/mobile/v1/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('product.below_regular_percent', 25)
        ->assertJsonPath('product.shops.0.bundle_text', BundlePriceLabel::forShop($product->shops->firstWhere('host', 'jumbo.com')))
        ->assertJsonPath('product.shops.1.bundle_text', null);
});

test('a price drop is given as a percentage', function (): void {
    $me = mobileUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR', 'last_notified_price' => '80.00']);
    mobileShop($product, 'ah.nl', '80.00', ['pack_quantity' => null, 'pack_unit' => null]);
    $product->refresh()->recomputeCheapestShop();
    PriceDropEvent::factory()->for($product)->create(['price_check_id' => PriceCheck::factory()->for($product->shops->firstOrFail())]);

    $this->getJson('/api/mobile/v1/products')->assertOk()->assertJsonPath('products.0.drop_percent', 20);
});

test('sets of the same item lead with the price per item, also in the history', function (): void {
    $me = mobileUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR', 'category' => ProductCategory::Kitchen]);
    mobileShop($product, 'xenos.nl', '5.99', ['pack_quantity' => '350.00', 'pack_unit' => 'ml']);
    $set = mobileShop($product, 'xenos.nl', '22.99', ['pack_quantity' => '1400.00', 'pack_unit' => 'ml', 'alt_pack_quantity' => '4.00', 'alt_pack_unit' => 'piece']);
    ProductCheapestHistory::factory()->for($product)->create([
        'started_at' => now()->subDay(), 'cheapest_price' => '5.99',
        'best_value_shop_id' => $set->id, 'best_value_price' => '22.99', 'pack_quantity' => '1400.00', 'pack_unit' => 'ml',
    ]);

    $this->getJson("/api/mobile/v1/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('product.price_text', '€5.75 each')
        ->assertJsonPath('product.shops.0.unit_price_text', '€5.75 each');

    $this->getJson("/api/mobile/v1/products/{$product->id}/history")
        ->assertOk()
        ->assertJsonPath('history.unit', 'item')
        ->assertJsonPath('history.unit_label', 'per item')
        ->assertJsonPath('history.rows.0.unit_price_text', '€5.75 each');
});

test('a sold-out product has no price to buy it at, and each shop keeps its last one', function (): void {
    $me = mobileUser();
    $product = mobileProduct($me);
    $product->shops()->update(['current_in_stock' => false]);
    $product->refresh()->recomputeCheapestShop();

    $this->getJson("/api/mobile/v1/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('product.price_text', '—')
        ->assertJsonPath('product.shops.0.price_text', '€3.99')
        ->assertJsonPath('product.best_shop', null)
        ->assertJsonPath('product.in_stock', false)
        ->assertJsonPath('product.shops.0.stock', 'out_of_stock')
        ->assertJsonPath('product.alert.form.pack_shops', []);
});

test('a product without a shop that is still read says nothing about stock', function (): void {
    $me = mobileUser();
    $product = Product::factory()->for($me)->create();
    Shop::factory()->for($product)->dead()->outOfStock()->create();

    $this->getJson("/api/mobile/v1/products/{$product->id}")->assertOk()->assertJsonPath('product.in_stock', null);
});

test('a shop outside the comparison says why, in the phones language', function (Closure $addShop, string $english, string $dutch): void {
    $me = mobileUser();
    $product = mobileProduct($me);
    $shop = $addShop($product);
    assert($shop instanceof Shop);

    foreach (['en' => $english, 'nl' => $dutch] as $language => $note) {
        $shops = $this->getJson("/api/mobile/v1/products/{$product->id}", ['Accept-Language' => $language])->assertOk()->collect('product.shops');

        expect($shops->firstWhere('id', $shop->id))->toMatchArray(['note' => $note]);
    }
})->with([
    'another currency' => [fn (Product $product): Shop => mobileShop($product, 'shop.example.com', '5.00', ['currency' => 'USD']), 'Priced in USD', 'Geprijsd in USD'],
    'another unit' => [fn (Product $product): Shop => mobileShop($product, 'shop.example.com', '5.00', ['pack_unit' => 'ml']), PackExclusion::UnitDoesNotConvert->label(), 'In een andere eenheid gemeten'],
    'no VAT' => [fn (Product $product): Shop => mobileShop($product, 'shop.example.com', '5.00', ['consumer_price_issue' => ConsumerPriceIssue::ExcludesVat]), ConsumerPriceIssue::ExcludesVat->label(), 'Prijs is zonder btw, dus niet te vergelijken'],
    'a link only' => [fn (Product $product): Shop => mobileShop($product, 'shop.example.com', '5.00', ['kind' => ShopKind::Reference]), (string) ShopKind::Reference->note(), 'DipCatch kan deze winkel niet lezen. Open de winkel om de prijs zelf te bekijken.'],
    'a comparison site' => [fn (Product $product): Shop => mobileShop($product, 'shop.example.com', '5.00', ['kind' => ShopKind::Reference, 'unreadable_reason' => ProbeFailure::NotAShop->value]), 'Comparison site. DipCatch tracks the shops it lists, not this page.', 'Vergelijkingssite. DipCatch volgt de winkels die erop staan, niet deze pagina.'],
]);

test('the history has one shape and names the shop behind each price', function (): void {
    $me = mobileUser();
    $product = mobileProduct($me);
    $product->cheapestHistory()->delete();
    $ah = $product->shops->firstWhere('host', 'ah.nl');
    $start = now()->subDays(10)->startOfSecond();
    ProductCheapestHistory::factory()->for($product)->create([
        'started_at' => $start, 'cheapest_price' => '3.99', 'cheapest_shop_id' => $ah?->id,
        'best_value_shop_id' => $ah?->id, 'best_value_price' => '3.99', 'pack_quantity' => '400.00', 'pack_unit' => 'g',
    ]);

    $response = $this->getJson("/api/mobile/v1/products/{$product->id}/history?range=30")->assertOk();

    expect($response->collect('history')->except('rows')->all())->toBe(['range' => '30', 'currency' => 'EUR', 'unit' => 'g', 'unit_label' => '/kg'])
        ->and($response->collect('history.rows.0')->all())->toBe([
            'at' => $start->toIso8601ZuluString(),
            'price' => 3.99,
            'price_text' => '€3.99',
            'unit_price' => 9.975,
            'unit_price_text' => '€9.98 /kg',
            'shop' => 'Albert Heijn',
            'unit_shop' => 'Albert Heijn',
            'bundle_text' => null,
            'alerted' => false,
        ]);
});

test('the history names the shop of the pack price and of the price per unit apart', function (): void {
    $product = mobileProduct(mobileUser());
    $product->cheapestHistory()->delete();
    $big = mobileShop($product, 'jumbo.com', '7.00', ['pack_quantity' => '1000.00', 'pack_unit' => 'g']);
    ProductCheapestHistory::factory()->for($product)->create([
        'started_at' => now()->subDays(10), 'cheapest_price' => '3.99', 'cheapest_shop_id' => $product->shops->firstWhere('host', 'ah.nl')?->id,
        'best_value_shop_id' => $big->id, 'best_value_price' => '7.00', 'pack_quantity' => '1000.00', 'pack_unit' => 'g',
    ]);

    $this->getJson("/api/mobile/v1/products/{$product->id}/history?range=30")
        ->assertOk()
        ->assertJsonPath('history.rows.0.shop', 'Albert Heijn')
        ->assertJsonPath('history.rows.0.unit_price_text', '€7.00 /kg')
        ->assertJsonPath('history.rows.0.unit_shop', 'Jumbo');
});

test('the history goes no further back than the plan, whatever range is asked for', function (string $plan, int $expected): void {
    Config::set('plans.free.history_days', $plan === 'free' ? 90 : null);
    $me = mobileUser();
    $product = mobileProduct($me);
    $product->cheapestHistory()->delete();
    ProductCheapestHistory::factory()->for($product)->create(['started_at' => now()->subDays(300), 'ended_at' => now()->subDays(200), 'cheapest_price' => '9.99']);
    ProductCheapestHistory::factory()->for($product)->create(['started_at' => now()->subDays(20), 'cheapest_price' => '3.99']);

    $prices = $this->getJson("/api/mobile/v1/products/{$product->id}/history?range=all")->assertOk()->collect('history.rows')->where('price', 9.99);

    expect(min(1, $prices->count()))->toBe($expected);
})->with([
    'a limit of 90 days' => ['free', 0],
    'no limit' => ['unlimited', 1],
]);

test('a range the app does not have is refused', function (): void {
    $product = mobileProduct(mobileUser());

    $this->getJson("/api/mobile/v1/products/{$product->id}/history?range=7")->assertUnprocessable()->assertJsonPath('error.code', 'invalid_input');
});

test('a product can be renamed and paused, each without touching the other', function (): void {
    $product = mobileProduct(mobileUser());

    $this->patchJson("/api/mobile/v1/products/{$product->id}", ['title' => 'Pizza Margherita'])
        ->assertOk()
        ->assertJsonPath('product.title', 'Pizza Margherita')
        ->assertJsonPath('product.image_url', 'https://cdn.example.com/pizza.jpg')
        ->assertJsonPath('product.paused', false);

    $this->patchJson("/api/mobile/v1/products/{$product->id}", ['paused' => true])->assertOk()->assertJsonPath('product.paused', true);
    expect($product->fresh())->active->toBeFalse()->title->toBe('Pizza Margherita');

    $this->patchJson("/api/mobile/v1/products/{$product->id}", ['paused' => false])->assertOk()->assertJsonPath('product.paused', false);
    expect($product->fresh()?->active)->toBeTrue();
});

test('an empty or too long title is refused', function (string $title): void {
    $product = mobileProduct(mobileUser());

    $this->patchJson("/api/mobile/v1/products/{$product->id}", ['title' => $title])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['title']]]]);

    expect($product->fresh()?->title)->toBe('Pizza');
})->with(['empty' => [''], 'too long' => [str_repeat('a', 256)]]);

test('a product can be deleted', function (): void {
    $product = mobileProduct(mobileUser());

    $this->deleteJson("/api/mobile/v1/products/{$product->id}")->assertNoContent();

    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();
});

test('removing the cheapest shop settles the next one', function (): void {
    $product = mobileProduct(mobileUser());
    $ah = $product->shops->firstWhere('host', 'ah.nl');

    $this->deleteJson("/api/mobile/v1/products/{$product->id}/shops/{$ah?->id}")
        ->assertOk()
        ->assertJsonPath('product.price_text', '€4.49')
        ->assertJsonPath('product.best_shop.host', 'jumbo.com')
        ->assertJsonCount(1, 'product.shops');

    expect($product->fresh()?->cheapest_price)->toBe('4.49');
});

test('a shop of another own product is not removed', function (): void {
    $me = mobileUser();
    $product = mobileProduct($me);
    $other = mobileProduct($me, ['title' => 'Other']);
    $shop = $other->shops->firstOrFail();

    $this->deleteJson("/api/mobile/v1/products/{$product->id}/shops/{$shop->id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');

    expect($shop->fresh())->not->toBeNull();
});

test('a price per unit is stored in the unit the app showed', function (): void {
    $product = mobileProduct(mobileUser());

    $this->putJson("/api/mobile/v1/products/{$product->id}/alert", ['kind' => 'unit', 'value' => '8.12349', 'unit' => 'g'])
        ->assertOk()
        ->assertJsonPath('product.has_target', true)
        ->assertJsonPath('product.alert.form.kind', 'unit')
        ->assertJsonPath('product.alert.form.target', '8.1234')
        ->assertJsonPath('product.alert.rules.0.is_target', true);

    expect($product->fresh())->unit_price_target->toBe('8.1234')->unit_price_target_unit->toBe('g')->unit_price_target_shop_id->toBeNull();
});

test('a price is cut to four decimals and never rounded up, however it is written', function (string|float $value, string $stored): void {
    $product = mobileProduct(mobileUser());

    $this->putJson("/api/mobile/v1/products/{$product->id}/alert", ['kind' => 'unit', 'value' => $value, 'unit' => 'g'])
        ->assertOk()
        ->assertJsonPath('product.alert.form.target', $stored);
})->with([
    'an exponent' => ['3.45e-1', '0.3450'],
    'a positive exponent' => ['1.23456E+2', '123.4560'],
    'an exponent just under a step' => ['1.234499999999999e0', '1.2344'],
    'a number just under a step' => [1.234499999999999, '1.2344'],
    'more zeros than the exponent undoes at first sight' => ['1' . str_repeat('0', 60) . 'e-60', '1.0000'],
    'a small number' => [0.0001, '0.0001'],
]);

test('a price for a pack without a size of its own is kept with its shop', function (): void {
    $product = Product::factory()->for(mobileUser())->create(['currency' => 'EUR']);
    $shop = mobileShop($product, 'ah.nl', '21.00', ['pack_quantity' => null, 'pack_unit' => null]);

    $this->putJson("/api/mobile/v1/products/{$product->id}/alert", ['kind' => 'pack', 'value' => '19.50', 'shop_id' => $shop->id])
        ->assertOk()
        ->assertJsonPath('product.alert.form.kind', 'pack')
        ->assertJsonPath('product.alert.form.target', '19.5000')
        ->assertJsonPath('product.alert.form.target_shop_id', $shop->id)
        ->assertJsonPath('product.alert.rules.0.note', 'the pack at Albert Heijn');
});

test('a target can be cleared', function (): void {
    $product = mobileProduct(mobileUser(), ['unit_price_target' => '8.0000', 'unit_price_target_unit' => 'g']);

    $this->deleteJson("/api/mobile/v1/products/{$product->id}/alert")
        ->assertOk()
        ->assertJsonPath('product.has_target', false)
        ->assertJsonPath('product.alert.form.target', null)
        ->assertJsonPath('product.alert.rules.0.is_target', false);

    expect($product->fresh())->unit_price_target->toBeNull()->unit_price_target_unit->toBeNull()->unit_price_target_effective->toBeNull();
});

test('a target that cannot be compared is refused and leaves the old one', function (array $body, string $message, ?Closure $change = null): void {
    $product = mobileProduct(mobileUser(), ['unit_price_target' => '8.0000', 'unit_price_target_unit' => 'g']);

    if ($change instanceof Closure) {
        $product->shops->each($change);
    }

    $shopId = $product->shops->firstWhere('host', 'ah.nl')?->id;

    $this->putJson("/api/mobile/v1/products/{$product->id}/alert", [...$body, ...($body['kind'] === 'pack' ? ['shop_id' => $shopId] : [])])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonPath('error.message', $message);

    expect($product->fresh()?->unit_price_target)->toBe('8.0000');
})->with([
    'another unit than the app showed' => [['kind' => 'unit', 'value' => '1.00', 'unit' => 'piece'], 'This product is compared in another unit now. Check the price and save again.'],
    'no unit any more' => [['kind' => 'unit', 'value' => '1.00', 'unit' => 'g'], 'This product is compared in another unit now. Check the price and save again.', fn (Shop $shop): bool => $shop->update(['pack_quantity' => null, 'pack_unit' => null])],
    'a sold-out shop' => [['kind' => 'pack', 'value' => '1.00'], 'You cannot buy it at that shop right now. Pick another shop.', fn (Shop $shop): bool => $shop->update(['current_in_stock' => false])],
    'a pack price of nothing per unit' => [['kind' => 'pack', 'value' => '0.01'], 'That price is too low. Enter a higher one.', fn (Shop $shop): bool => $shop->update(['pack_quantity' => '900000.00'])],
]);

test('an alert body that is not complete is refused', function (array $body, string $field): void {
    $product = mobileProduct(mobileUser());

    $this->putJson("/api/mobile/v1/products/{$product->id}/alert", $body)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);
})->with([
    'no kind' => [['value' => '1.00'], 'kind'],
    'a kind the app does not have' => [['kind' => 'percent', 'value' => '10'], 'kind'],
    'no unit' => [['kind' => 'unit', 'value' => '1.00'], 'unit'],
    'no shop' => [['kind' => 'pack', 'value' => '1.00'], 'shop_id'],
    'no price' => [['kind' => 'unit', 'unit' => 'g'], 'value'],
    'a price of zero' => [['kind' => 'unit', 'value' => '0', 'unit' => 'g'], 'value'],
    'a price with a comma' => [['kind' => 'unit', 'value' => '1,50', 'unit' => 'g'], 'value'],
]);

test('a link is previewed, saved as a product, and a second shop is added to it', function (): void {
    Http::fake([...fakeJsonLdOffer(), ...fakeJsonLdOffer('https://other.example.com/p/2', '45.00')]);
    $me = mobileUser();

    $draft = $this->postJson('/api/mobile/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->assertJsonPath('page.price_text', '€50.00')
        ->assertJsonPath('match.kind', 'none')
        ->json('draft');

    $id = $this->postJson('/api/mobile/v1/products', ['draft' => $draft, 'title' => 'My item'])
        ->assertCreated()
        ->assertJsonPath('product.price_text', '€50.00')
        ->json('product.id');
    assert(is_string($id));

    $shopDraft = $this->postJson("/api/mobile/v1/products/{$id}/shops/preview", ['url' => 'https://other.example.com/p/2'])
        ->assertOk()
        ->assertJsonPath('page.price_text', '€45.00')
        ->json('draft');

    $this->postJson("/api/mobile/v1/products/{$id}/shops", ['draft' => $shopDraft])
        ->assertCreated()
        ->assertJsonPath('product.price_text', '€45.00')
        ->assertJsonPath('product.shop_count', 2);

    expect($me->products()->count())->toBe(1);
});

test('the plan limit is explained in the phones language', function (): void {
    Http::fake(fakeJsonLdOffer());
    Config::set('plans.free.max_products', 1);
    $me = mobileUser();
    $draft = $this->postJson('/api/mobile/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])->assertOk()->json('draft');
    Product::factory()->for($me)->create();

    $message = $this->postJson('/api/mobile/v1/products', ['draft' => $draft, 'title' => 'My item'], ['Accept-Language' => 'nl'])
        ->assertJsonPath('error.code', 'plan_limit')
        ->json('error.message');

    expect($message)->toStartWith('Met je abonnement volg je één product.');
});

test('a search by name gives results with a link to preview', function (): void {
    seedChains();
    seedRow('ah', 'AH Halfvolle melk', '1 l', '1.19');
    mobileUser();

    $response = $this->getJson('/api/mobile/v1/search?q=' . urlencode('halfvolle melk'))->assertOk()->assertJsonPath('incomplete', false);
    $result = $response->json('results.0');
    assert(is_array($result));

    expect(array_keys($result))->toBe(['source', 'title', 'shop', 'host', 'url', 'price_text', 'pack_text', 'image_url'])
        ->and($result)->toMatchArray(['title' => 'AH Halfvolle melk', 'host' => 'ah.nl', 'price_text' => '€1.19', 'pack_text' => '1 l', 'image_url' => null])
        ->and($result['url'])->toStartWith('https://');
});

test('a search text that is too short or too long is refused', function (string $text): void {
    mobileUser();

    $this->getJson('/api/mobile/v1/search?q=' . urlencode($text))->assertUnprocessable()->assertJsonPath('error.code', 'invalid_input');
})->with([
    'nothing' => [''],
    'two characters' => ['ah'],
    'nothing left without the operators' => ['site:example.com -milk'],
    'too long' => [str_repeat('a', 201)],
]);

test('too many searches in a minute answer rate limited', function (): void {
    mobileUser();

    for ($search = 0; $search < 20; $search++) {
        $this->getJson('/api/mobile/v1/search?q=melk')->assertOk();
    }

    $this->getJson('/api/mobile/v1/search?q=melk')->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited');
});

test('no product answer falls back to English on a Dutch phone', function (): void {
    $me = mobileUser();
    $sized = mobileProduct($me, ['unit_price_target' => '8.0000', 'unit_price_target_unit' => 'g']);
    mobileShop($sized, 'shop.example.com', '5.00', ['pack_quantity' => '4.00', 'pack_unit' => 'piece']);
    $paused = mobileProduct($me, ['unit_price_target' => '8.0000', 'unit_price_target_unit' => 'pack']);
    $pieces = Product::factory()->for($me)->create(['currency' => 'EUR']);
    mobileShop($pieces, 'ah.nl', '2.00', ['pack_quantity' => '1.00', 'pack_unit' => 'piece']);
    mobileShop($pieces, 'jumbo.com', '9.00', ['pack_quantity' => '6.00', 'pack_unit' => 'piece']);

    $missing = [];
    Lang::handleMissingKeysUsing(function (string $key) use (&$missing): void {
        $missing[$key] = true;
    });

    try {
        foreach ([$sized, $paused, $pieces] as $product) {
            $this->getJson("/api/mobile/v1/products/{$product->id}", ['Accept-Language' => 'nl'])->assertOk();
            $this->getJson("/api/mobile/v1/products/{$product->id}/history", ['Accept-Language' => 'nl'])->assertOk();
        }
    } finally {
        Lang::handleMissingKeysUsing(null);
    }

    expect(array_keys($missing))
        ->toBeEmpty();
});
