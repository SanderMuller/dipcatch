<?php declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Product;
use App\Models\User;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

it('sends an unverified user away from the app', function (): void {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('app.dashboard'))->assertRedirect(route('verification.notice'));
});

it('sends a guest to login', function (): void {
    $this->get(route('app.dashboard'))->assertRedirect(route('login'));
});

it('lets a verified user in', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('app.dashboard'))->assertOk();
});

it('tells the layout who is signed in', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Robin Example', 'is_admin' => true]));

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('auth.user.name', 'Robin Example')
        ->where('auth.user.initials', 'RE')
        ->where('auth.user.isAdmin', true)
        ->has('csrfToken'));

    $this->actingAs(User::factory()->create(['is_admin' => false]));

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.isAdmin', false));
});

it('registers the routes no other test reaches by name', function (string $name): void {
    expect(resolve(Router::class)->getRoutes()->getByName($name))->not->toBeNull();
})->with([
    'app.products.create-manual',
    'app.notifications',
]);

it('asks for the timezone on every page until the account has one', function (): void {
    // A user who never opens settings would otherwise keep a wrong digest hour.
    $this->actingAs(User::factory()->create(['timezone_detected_at' => null]));

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.needsTimezone', true));

    $this->actingAs(User::factory()->create(['timezone' => 'Europe/Amsterdam', 'timezone_detected_at' => now()]));

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.needsTimezone', false));
});

it('works out only the parts of the layout a poll asks for', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->reloadOnly(['bell', 'shoppingMenu'], fn (AssertableInertia $reload): AssertableInertia => $reload
            ->has('bell')
            ->has('shoppingMenu')
            ->missing('days')
            ->missing('proPitch')
            ->missing('aiOffer')));
});

it('opens a redirect out of the app as a new address, and follows one inside it', function (string $target, int $status): void {
    $this->actingAs(User::factory()->create());

    resolve(Router::class)->post('/test-redirect', fn () => redirect()->to($target))->middleware(['web', HandleInertiaRequests::class]);

    $response = $this->post('/test-redirect', [], ['X-Inertia' => 'true'])->assertStatus($status);

    if ($status === 409) {
        $response->assertHeader('X-Inertia-Location', $target);
    }
})->with([
    'another site' => ['https://checkout.stripe.com/c/pay/1', 409],
    'a page Blade renders' => [fn (): string => route('pricing'), 409],
    'an address without a route' => ['https://dipcatch.test/nothing-here', 409],
    'a page of the app' => [fn (): string => route('app.changelog'), 302],
]);

it('keeps no copy of a signed-in page in the browser', function (string $route): void {
    $this->actingAs(User::factory()->create());

    expect($this->get(route($route))->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
})->with(['app.dashboard', 'app.changelog', 'profile.edit']);

it('makes the browser forget the pages of a session that ended by itself', function (): void {
    expect($this->get(route('login'))->assertOk()->inertiaPage())->toHaveKey('clearHistory', true);
});

it('lets an account without a verified address use the layout around its profile page', function (): void {
    $user = User::factory()->unverified()->create();
    $product = Product::factory()->for($user)->create(['listed_at' => now()]);
    $this->actingAs($user);

    $this->get(route('profile.edit'))->assertOk();
    $this->getJson(route('app.search', ['q' => 'x']))->assertOk();
    $this->from(route('profile.edit'))->delete(route('app.shopping-list.items.destroy', $product))->assertRedirect(route('profile.edit'));
    $this->from(route('profile.edit'))->post(route('app.alerts.read-all'))->assertRedirect(route('profile.edit'));

    expect($product->refresh()->listed_at)->toBeNull();
});

it('keeps what the pages themselves do behind a verified address', function (): void {
    $user = User::factory()->unverified()->create();
    $product = Product::factory()->for($user)->create();
    $this->actingAs($user);

    $this->get(route('app.products.show', $product))->assertRedirect(route('verification.notice'));
    $this->post(route('app.shopping-list.items.store', $product))->assertRedirect(route('verification.notice'));
    $this->post(route('app.ai-prompts.switch-on', 'product_list'))->assertRedirect(route('verification.notice'));
    $this->post(route('app.ai-prompts.dismiss', 'product_list'))->assertRedirect(route('verification.notice'));

    expect($product->refresh()->listed_at)->toBeNull();
});

it('refuses a request of a timer without sending the page elsewhere', function (string $route, bool $signedIn, bool $newVersion): void {
    $this->actingAs(User::factory()->create());
    // The version is known once a page was opened.
    $this->get(route('app.changelog'))->assertOk();
    $version = Inertia::getVersion();

    if (! $signedIn) {
        auth()->logout();
    }

    $this->get(route($route), [
        'X-Inertia' => 'true',
        'X-Timed-Request' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => $newVersion ? 'older' : $version,
    ])->assertUnauthorized()->assertContent('');
})->with([
    'the session ended' => ['app.dashboard', false, false],
    'the password has to be confirmed again' => ['security.edit', true, false],
    'a new version is live' => ['app.dashboard', true, true],
]);

it('goes back to the page it came from, also without a referrer', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    // The version is known once a page was opened.
    $this->get(route('app.changelog'))->assertOk();
    $version = Inertia::getVersion();
    $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $version];

    $this->get(route('app.shopping-list'), $inertia)->assertOk();
    $this->flushHeaders()->post(route('app.alerts.read-all'), [], $inertia)->assertRedirect(route('app.shopping-list'));
});
