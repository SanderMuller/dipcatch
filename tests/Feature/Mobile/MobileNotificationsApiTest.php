<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\StripeDispute;
use App\Models\User;
use App\Notifications\BillingIncidentNotification;
use App\Notifications\PriceDropNotification;
use App\Notifications\SubscriptionPaymentFailedNotification;
use App\Notifications\TargetPriceNotification;
use App\Notifications\TestNotification;
use App\Notifications\UnitPriceTargetNotification;
use App\Services\Drops\DropOutcome;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** The Alerts screen of the DipCatch app. */
beforeEach(function (): void {
    Cache::flush();
    Carbon::setTestNow('2026-12-26 10:15:30');
});

/**
 * 200 g for €1.69 at ah.nl, and 1 kg for €5.38 at lidl.nl: the small pack
 * costs less, the large one less per kilo.
 */
function mobileAlertProduct(User $user): Product
{
    $product = Product::factory()->for($user)->create(['title' => 'Coffee', 'currency' => 'EUR', 'image_url' => 'https://cdn.example.com/coffee.jpg', 'target_price' => '1.75']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'currency' => 'EUR', 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://lidl.nl/p/1', 'currency' => 'EUR', 'current_price' => '5.38', 'pack_quantity' => '1000.00', 'pack_unit' => 'g']);
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

/** Stores a real notification's own payload, whatever channels it would use. */
function mobileStoreAlert(User $user, Notification $notification, bool $read = false): string
{
    assert(method_exists($notification, 'toDatabase'));
    $id = (string) Str::uuid();

    $user->notifications()->create([
        'id' => $id,
        'type' => $notification::class,
        'data' => $notification->toDatabase($user),
        'read_at' => $read ? now() : null,
    ]);

    return $id;
}

function mobileDrop(?string $unit = 'g'): DropOutcome
{
    return new DropOutcome(
        belowThreshold: true,
        needsConfirmation: false,
        referencePrice: '6.00',
        referenceKind: 'median_30d',
        dropAbsolute: null,
        dropPercent: '10.33',
        thresholdAbs: '0.10',
        thresholdPct: '10.00',
        referenceUnitPrice: $unit === null ? null : '6.0000',
        newUnitPrice: $unit === null ? null : '5.3800',
        comparisonUnit: $unit,
    );
}

test('an alert has the shape installed apps read', function (): void {
    $me = mobileUser();
    $product = mobileAlertProduct($me);
    $id = mobileStoreAlert($me, new PriceDropNotification($product, mobileDrop(), (string) Str::uuid()));

    $this->getJson('/api/mobile/v1/notifications')->assertOk()->assertExactJson([
        'unread_count' => 1,
        'notifications' => [[
            'id' => $id,
            'title' => 'Coffee',
            'body' => null,
            'price_text' => '€5.38 /kg',
            'detail_text' => "Lidl · €5.38 for 1 kg\n↓ 10.3% per kilo · was €6.00 /kg",
            'product_id' => $product->id,
            'image_url' => 'https://cdn.example.com/coffee.jpg',
            'unread' => true,
            'at' => '2026-12-26T10:15:30Z',
        ]],
    ]);
});

test('each type of notification says what it is about', function (Closure $store, array $expected): void {
    $me = mobileUser();
    $store($me, mobileAlertProduct($me));

    $row = $this->getJson('/api/mobile/v1/notifications')->assertOk()->json('notifications.0');
    assert(is_array($row));

    expect(array_intersect_key($row, $expected))->toBe($expected);
})->with([
    'a drop of a pack price' => [
        fn (User $me, Product $product): string => mobileStoreAlert($me, new PriceDropNotification($product, mobileDrop(unit: null), (string) Str::uuid())),
        ['title' => 'Coffee', 'body' => null, 'price_text' => '€1.69', 'detail_text' => "Albert Heijn\n↓ 10.3%"],
    ],
    'a target for the pack' => [
        fn (User $me, Product $product): string => mobileStoreAlert($me, new TargetPriceNotification($product, $product->shops()->where('host', 'ah.nl')->firstOrFail(), '1.69')),
        ['title' => 'Coffee', 'body' => null, 'price_text' => '€1.69 for 200 g', 'detail_text' => "Albert Heijn · €8.45 /kg\nYour target: €1.75\nBetter value: €5.38 /kg at Lidl"],
    ],
    'a target per unit' => [
        fn (User $me, Product $product): string => mobileStoreAlert($me, new UnitPriceTargetNotification($product, $product->shops()->where('host', 'lidl.nl')->firstOrFail(), '5.3800')),
        ['title' => 'Coffee', 'body' => null, 'price_text' => '€5.38 /kg', 'detail_text' => 'Lidl · €5.38 for 1 kg'],
    ],
    'a failed payment' => [
        fn (User $me, Product $product): string => mobileStoreAlert($me, new SubscriptionPaymentFailedNotification(499, 'eur')),
        ['title' => 'Payment failed', 'body' => 'The card on file was declined for €4.99.', 'price_text' => null, 'detail_text' => null, 'product_id' => null, 'image_url' => null],
    ],
    'a billing incident' => [
        fn (User $me, Product $product): string => mobileStoreAlert($me, BillingIncidentNotification::disputeOpened(StripeDispute::factory()->make(['user_id' => null, 'amount' => 499, 'currency' => 'eur', 'reason' => null]))),
        ['title' => 'Chargeback opened: €4.99', 'price_text' => null, 'detail_text' => null, 'product_id' => null],
    ],
    'a test' => [
        fn (User $me, Product $product): string => mobileStoreAlert($me, new TestNotification()),
        ['title' => 'DipCatch test notification', 'body' => 'In-app notifications are working.', 'price_text' => null, 'detail_text' => null],
    ],
]);

test('no answer names a link of the website, so none can lead to its billing page', function (): void {
    $me = mobileUser();
    mobileStoreAlert($me, new SubscriptionPaymentFailedNotification(499, 'eur'));

    expect((string) $this->getJson('/api/mobile/v1/notifications')->assertOk()->getContent())->not->toContain('billing');
});

test('an alert outlives its product, and never shows someone else\'s', function (): void {
    $me = mobileUser();
    $deleted = mobileAlertProduct($me);
    mobileStoreAlert($me, new PriceDropNotification($deleted, mobileDrop(), (string) Str::uuid()));
    mobileStoreAlert($me, new PriceDropNotification(mobileAlertProduct(User::factory()->create()), mobileDrop(), (string) Str::uuid()));
    $deleted->delete();

    $this->getJson('/api/mobile/v1/notifications')
        ->assertOk()
        ->assertJsonCount(2, 'notifications')
        ->assertJsonPath('notifications.0.title', 'Coffee')
        ->assertJsonPath('notifications.0.product_id', null)
        ->assertJsonPath('notifications.0.image_url', null)
        ->assertJsonPath('notifications.1.product_id', null)
        ->assertJsonPath('notifications.1.image_url', null);
});

test('an alert reads in the phone\'s language', function (): void {
    $me = mobileUser();
    $product = mobileAlertProduct($me);
    mobileStoreAlert($me, new TargetPriceNotification($product, $product->shops()->where('host', 'ah.nl')->firstOrFail(), '1.69'));

    $this->getJson('/api/mobile/v1/notifications', ['Accept-Language' => 'nl-NL'])
        ->assertOk()
        ->assertJsonPath('notifications.0.price_text', '€1.69 voor 200 g')
        ->assertJsonPath('notifications.0.detail_text', "Albert Heijn · €8.45 /kg\nJouw richtprijs: €1.75\nVoordeliger: €5.38 /kg bij Lidl");
});

test('the newest 50 come first, and the unread count covers the rest too', function (): void {
    $me = mobileUser();
    $oldest = mobileStoreAlert($me, new TestNotification());

    for ($stored = 1; $stored < 50; $stored++) {
        $this->travel(1)->minutes();
        mobileStoreAlert($me, new TestNotification());
    }

    $this->travel(1)->minutes();
    $newest = mobileStoreAlert($me, new TestNotification());

    mobileStoreAlert(User::factory()->create(), new TestNotification());

    $answer = $this->getJson('/api/mobile/v1/notifications')
        ->assertOk()
        ->assertJsonPath('unread_count', 51)
        ->assertJsonCount(50, 'notifications')
        ->assertJsonPath('notifications.0.id', $newest);

    expect($answer->json('notifications.*.id'))->not->toContain($oldest);
});

test('named alerts are marked as read, and only this account\'s', function (): void {
    $me = mobileUser();
    $other = User::factory()->create();
    $read = mobileStoreAlert($me, new TestNotification());
    $unread = mobileStoreAlert($me, new TestNotification());
    $foreign = mobileStoreAlert($other, new TestNotification());

    $this->postJson('/api/mobile/v1/notifications/read', ['ids' => [$read, $foreign]])
        ->assertOk()
        ->assertExactJson(['unread_count' => 1]);

    expect($me->unreadNotifications()->pluck('id')->all())->toBe([$unread])
        ->and($other->unreadNotifications()->count())->toBe(1);
});

test('without ids every alert is marked as read, and an empty list marks none', function (): void {
    $me = mobileUser();
    $other = User::factory()->create();
    mobileStoreAlert($me, new TestNotification());
    mobileStoreAlert($me, new TestNotification());
    mobileStoreAlert($other, new TestNotification());

    $this->postJson('/api/mobile/v1/notifications/read', ['ids' => []])->assertOk()->assertExactJson(['unread_count' => 2]);
    $this->postJson('/api/mobile/v1/notifications/read')->assertOk()->assertExactJson(['unread_count' => 0]);

    expect($other->unreadNotifications()->count())->toBe(1);
});

test('ids that are not a list of ids are refused and mark nothing', function (mixed $ids): void {
    $me = mobileUser();
    mobileStoreAlert($me, new TestNotification());

    $this->postJson('/api/mobile/v1/notifications/read', ['ids' => $ids])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input');

    expect($me->unreadNotifications()->count())->toBe(1);
})->with(['null' => [null], 'text' => ['all'], 'a malformed id' => [['nope']]]);
