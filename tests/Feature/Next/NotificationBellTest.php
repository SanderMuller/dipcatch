<?php declare(strict_types=1);

use App\Http\Web\Data\AlertItem;
use App\Http\Web\Data\Bell;
use App\Http\Web\ShellPresenter;
use App\Models\Product;
use App\Models\User;
use App\Notifications\PriceDropNotification;
use App\Notifications\TargetPriceNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * Writes a notification row in this app's shape — no `format` key, which is
 * exactly why Filament's own bell never displayed one.
 *
 * @param  array<string, mixed>  $data
 */
function storeNotification(User $user, array $data = [], ?string $readAt = null, string $type = PriceDropNotification::class): string
{
    $id = (string) Str::uuid();

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => $type,
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => json_encode([
            'title' => 'Coffee beans 1 kg',
            'currency' => 'EUR',
            'new_price' => '12.49',
            'host' => 'jumbo.com',
            'view_url' => '/app/products/abc',
            ...$data,
        ], JSON_THROW_ON_ERROR),
        'read_at' => $readAt,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

function firstAlertOf(User $user): AlertItem
{
    return ShellPresenter::bell($user)->items[0];
}

it('is on every page of the app', function (): void {
    $user = User::factory()->create();
    storeNotification($user);

    $this->actingAs($user)
        ->get(route('app.changelog'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('bell.unreadCount', 1)
            ->where('bell.items.0.title', 'Coffee beans 1 kg'));
});

it('shows a notification that Filaments own bell would have hidden', function (): void {
    $user = User::factory()->create();
    storeNotification($user);

    // The row carries no `data->format`, which is the filter Filament's bell
    // applies. Showing it is the whole point of this bell.
    expect(firstAlertOf($user))->toMatchArray(['title' => 'Coffee beans 1 kg', 'host' => 'Jumbo']);
});

it('discloses bundle terms in notification rows', function (): void {
    $user = User::factory()->create();
    storeNotification($user, [
        'new_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
    ]);

    expect(firstAlertOf($user))
        ->toMatchArray(['regularPrice' => '€2.85'])
        ->and(firstAlertOf($user)->bundleLabel)->toContain('2 for €4.00', 'or €2.85 each');
});

it('leaves out a bundle line whose row carries no single item price', function (): void {
    $user = User::factory()->create();
    storeNotification($user, [
        'new_price' => '2.00',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
    ]);

    // Without the single-item price there is nothing to compare against, so
    // the row cannot state that the bundle is the cheaper way to buy.
    expect(firstAlertOf($user))->toMatchArray(['title' => 'Coffee beans 1 kg', 'bundleLabel' => null, 'regularPrice' => null]);
});

it('leaves out a bundle line that costs more per item than the shelf price', function (): void {
    $user = User::factory()->create();
    storeNotification($user, [
        'new_price' => '3.00',
        'single_item_price' => '2.50',
        'bundle_quantity' => 2,
        'bundle_total_price' => '6.00',
    ]);

    expect(firstAlertOf($user))->toMatchArray(['title' => 'Coffee beans 1 kg', 'bundleLabel' => null, 'regularPrice' => null]);
});

it('counts only unread notifications', function (): void {
    $user = User::factory()->create();
    storeNotification($user);
    storeNotification($user);
    storeNotification($user, readAt: now()->toDateTimeString());

    expect(ShellPresenter::bell($user))->unreadCount->toBe(2)->items->toHaveCount(3);
});

it('clears the badge when everything is marked read', function (): void {
    $user = User::factory()->create();
    storeNotification($user);

    $this->actingAs($user)->from(route('app.changelog'))->post(route('app.alerts.read-all'))->assertRedirect(route('app.changelog'));

    expect(ShellPresenter::bell($user)->unreadCount)->toBe(0);
});

it('marks a single notification read', function (): void {
    $user = User::factory()->create();
    $id = storeNotification($user);

    storeNotification($user);

    $this->actingAs($user)->post(route('app.alerts.read', $id))->assertNoContent();

    expect($user->unreadNotifications()->count())->toBe(1)
        ->and($user->readNotifications()->sole()->id)->toBe($id);
});

it('draws the bell again for an alert without a page to open', function (): void {
    $user = User::factory()->create();
    $id = storeNotification($user);

    $this->actingAs($user)->from(route('app.changelog'))
        ->post(route('app.alerts.read', $id), [], ['X-Inertia' => 'true'])
        ->assertRedirect(route('app.changelog'));

    expect($user->unreadNotifications()->count())->toBe(0);
});

it('marks no notification of another user read', function (): void {
    $theirs = User::factory()->create();
    $id = storeNotification($theirs);

    $this->actingAs(User::factory()->create());
    $this->post(route('app.alerts.read', $id))->assertNoContent();
    $this->post(route('app.alerts.read-all'))->assertRedirect();

    expect($theirs->unreadNotifications()->count())->toBe(1);
});

it('never shows another users notifications', function (): void {
    $mine = User::factory()->create();
    $theirs = User::factory()->create();
    storeNotification($theirs, ['title' => 'Somebody elses product']);

    expect(ShellPresenter::bell($mine))->toEqual(new Bell(unreadCount: 0, items: []));
});

it('renders a notification type that carries no link or price', function (): void {
    $user = User::factory()->create();

    // A billing incident stores kind/title/body and no view_url at all.
    storeNotification($user, [
        'title' => 'Chargeback lost',
        'body' => 'Pro was withdrawn.',
        'view_url' => null,
        'new_price' => null,
        'host' => null,
    ]);

    expect(firstAlertOf($user))->toMatchArray(['title' => 'Chargeback lost', 'body' => 'Pro was withdrawn.', 'url' => null, 'price' => null]);
});

it('keeps showing rows written before in-app alerts were switched off', function (): void {
    $user = User::factory()->create(['notify_via_filament' => true]);
    storeNotification($user);

    $user->forceFill(['notify_via_filament' => false])->save();

    // Turning the preference off stops new rows arriving; it does not delete
    // the history a user already has.
    expect(firstAlertOf($user)->title)->toBe('Coffee beans 1 kg');
});

it('leads a per-unit drop with its unit price and names the pack', function (): void {
    $user = User::factory()->create();
    storeNotification($user, [
        'host' => 'dirk.nl',
        'new_price' => '2.75',
        'new_unit_price' => '12.1145',
        'comparison_unit' => 'g',
        'pack_quantity' => '227',
        'pack_unit' => 'g',
        'drop_percent' => 3.7,
        'reference_unit_price' => '12.5826',
    ]);

    expect(firstAlertOf($user))->toMatchArray(['leadsWithUnit' => true, 'unitFigure' => '€12.11 /kg', 'host' => 'Dirk', 'pack' => '€2.75 for 227 g', 'change' => '↓ 3.7% per kilo · was €12.58 /kg']);
});

it('renders a drop written before the pack size was stored from the unit figures it has', function (): void {
    $user = User::factory()->create();
    storeNotification($user, ['new_price' => '2.75', 'new_unit_price' => '12.1145', 'comparison_unit' => 'g']);

    expect(firstAlertOf($user))->toMatchArray(['leadsWithUnit' => true, 'unitFigure' => '€12.11 /kg', 'pack' => '€2.75']);
});

it('renders a row with no unit figures as the pack price it stored', function (): void {
    $user = User::factory()->create();
    storeNotification($user);

    expect(firstAlertOf($user))->toMatchArray(['leadsWithUnit' => false, 'unitFigure' => null, 'pack' => '€12.49', 'host' => 'Jumbo']);
});

it('renders a unit-target row from the label it stored before the unit code', function (): void {
    $user = User::factory()->create();
    storeNotification($user, ['unit_price' => '0.4500', 'unit_price_label' => '/stuk', 'new_price' => '1.80']);

    expect(firstAlertOf($user))->toMatchArray(['leadsWithUnit' => true, 'unitFigure' => '€0.4500 /stuk', 'host' => 'Jumbo', 'pack' => '€1.80']);
});

it('renders a row per item when the alert kept the size of one item', function (): void {
    $user = User::factory()->create();
    storeNotification($user, [
        'new_price' => '22.99',
        'new_unit_price' => '16.4214',
        'reference_unit_price' => '18.0000',
        'comparison_unit' => 'ml',
        'drop_percent' => '8.77',
        'item_size' => 350,
    ]);

    expect(firstAlertOf($user)->unitFigure)->toBe('€5.75 each')
        ->and(firstAlertOf($user)->change)->toContain('per item · was €6.30 each');
});

it('leads a target-price row with the pack price and names the better buy', function (): void {
    $user = User::factory()->create();
    storeNotification($user, [
        'host' => 'ah.nl',
        'new_price' => '1.69',
        'target_price' => '1.75',
        'unit_price' => '8.4500',
        'unit' => 'g',
        'pack_quantity' => '200',
        'pack_unit' => 'g',
        'better_value_host' => 'lidl.nl',
        'better_value_unit_price' => '5.3784',
    ], type: TargetPriceNotification::class);

    expect(firstAlertOf($user))->toMatchArray([
        'leadsWithUnit' => false,
        'pack' => '€1.69 for 200 g',
        'host' => 'Albert Heijn',
        'unitFigure' => '€8.45 /kg',
        'target' => 'Your target: €1.75',
        'betterValue' => 'Better value: €5.38 /kg at Lidl',
    ]);
});

it('names the unit in the reader\'s language from the stored code', function (): void {
    $user = User::factory()->create();
    storeNotification($user, ['new_price' => '21.99', 'new_unit_price' => '0.0275', 'comparison_unit' => 'piece']);

    app()->setLocale('nl');

    expect(ShellPresenter::bell($user)->items[0]->unitFigure)->toBe('€0.0275 /stuk');
});

it('shows the product picture beside an alert, and only for this account\'s products', function (): void {
    $user = User::factory()->create();
    $mine = Product::factory()->for($user)->create(['image_url' => 'https://example.test/mine.png']);
    $theirs = Product::factory()->create(['image_url' => 'https://example.test/theirs.png']);
    storeNotification($user, ['product_id' => $mine->id]);
    storeNotification($user, ['product_id' => $theirs->id, 'title' => 'Not mine']);
    storeNotification($user, ['product_id' => 'not-a-uuid', 'title' => 'Broken id']);

    expect(collect(ShellPresenter::bell($user)->items)->pluck('image', 'title')->all())->toEqual([
        'Coffee beans 1 kg' => 'https://example.test/mine.png',
        'Not mine' => null,
        'Broken id' => null,
    ]);
});
