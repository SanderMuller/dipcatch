<?php declare(strict_types=1);

use App\Enums\SupportRequestType;
use App\Mail\SupportRequestMail;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * @return TestResponse<Response>
 */
function sendSupport(User $user, SupportRequestType $type, string $message, string $shopUrl = ''): TestResponse
{
    return test()->actingAs($user)
        ->from(route('app.support'))
        ->post(route('app.support.store'), ['requestType' => $type->value, 'shopUrl' => $shopUrl, 'message' => $message]);
}

test('guests cannot open the support form', function (): void {
    $this->get('/app/support')->assertRedirect(route('login'));
    $this->post(route('app.support.store'))->assertRedirect(route('login'));
});

test('verified users can open the support form', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/app/support')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('support')
            ->has('types', 4)
            ->where('types.2.label', 'Report a shop problem')
            ->where('types.2.needsShopUrl', true)
            ->where('prefill', ['type' => 'feedback', 'shopUrl' => '']));
});

test('shop support links prefill the request type and product URL', function (): void {
    $user = User::factory()->create();
    $shopUrl = 'https://shop.example.test/products/coffee';

    $this->actingAs($user)
        ->get(route('app.support', ['type' => SupportRequestType::ShopIssue->value, 'shop_url' => $shopUrl]))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('prefill', ['type' => 'shop_issue', 'shopUrl' => $shopUrl]));
});

test('a mistyped support link still opens the form', function (array $query): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app.support', $query))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('prefill', ['type' => 'feedback', 'shopUrl' => '']));
})->with([
    'unknown type' => [['type' => 'complaint']],
    'not text' => [['type' => ['shop_issue'], 'shop_url' => ['https://shop.example.test']]],
]);

test('shop request links use the support form for signed-in users', function (): void {
    $user = User::factory()->create();
    $shopUrl = 'https://shop.example.test/products/coffee';

    $this->actingAs($user);

    $html = Blade::render('<x-shop-request-link :url="$url" />', ['url' => $shopUrl]);

    expect($html)->toContain(e(route('app.support', [
        'type' => SupportRequestType::ShopRequest->value,
        'shop_url' => $shopUrl,
    ])));
});

test('shop requests and shop problems require a valid shop URL', function (SupportRequestType $requestType): void {
    $user = User::factory()->create();

    $send = fn (?string $shopUrl): TestResponse => $this->actingAs($user)->post(route('app.support.store'), [
        'requestType' => $requestType->value,
        'shopUrl' => $shopUrl,
        'message' => 'Please take a look at this shop.',
    ]);

    $send('')->assertSessionHasErrors(['shopUrl' => 'The Shop URL field is required when Request type is ' . $requestType->value . '.']);
    $send('not a URL')->assertSessionHasErrors('shopUrl');
    $send('ftp://shop.example.test/product')->assertSessionHasErrors('shopUrl');
})->with([
    'shop request' => SupportRequestType::ShopRequest,
    'shop problem' => SupportRequestType::ShopIssue,
]);

test('a shop URL sent with a request that is not about a shop is left out', function (): void {
    Mail::fake();
    config()->set('site.contact_email', 'support@dipcatch.test');

    sendSupport(User::factory()->create(), SupportRequestType::Feedback, 'The dashboard is easy to understand now.', 'https://shop.example.test/a')
        ->assertSessionHasNoErrors();

    Mail::assertSent(SupportRequestMail::class, fn (SupportRequestMail $mail): bool => $mail->shopUrl === null);
});

test('the message and the type are checked', function (array $input, string $field): void {
    Mail::fake();

    $this->actingAs(User::factory()->create())
        ->post(route('app.support.store'), ['requestType' => 'feedback', 'shopUrl' => '', 'message' => 'Long enough to send.', ...$input])
        ->assertSessionHasErrors($field);

    Mail::assertNothingSent();
})->with([
    'no message' => [['message' => ''], 'message'],
    'too short' => [['message' => 'Hi'], 'message'],
    'too long' => [['message' => str_repeat('a', 5001)], 'message'],
    'unknown type' => [['requestType' => 'complaint'], 'requestType'],
]);

test('submitting a support request emails DipCatch with user and request details', function (): void {
    Mail::fake();
    config()->set('site.contact_email', 'support@dipcatch.test');
    $user = User::factory()->create([
        'name' => 'Robin Example',
        'email' => 'robin@example.test',
    ]);

    sendSupport($user, SupportRequestType::ShopIssue, 'DipCatch shows the old price for this product.', 'https://www.example-shop.test/products/coffee')
        ->assertRedirect(route('app.support'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['variant' => 'success', 'text' => 'Message sent.']);

    Mail::assertSent(SupportRequestMail::class, function (SupportRequestMail $mail) use ($user): bool {
        return $mail->hasTo('support@dipcatch.test')
            && $mail->hasReplyTo($user->email, $user->name)
            && $mail->requestType === SupportRequestType::ShopIssue
            && $mail->shopUrl === 'https://www.example-shop.test/products/coffee'
            && $mail->message === 'DipCatch shows the old price for this product.'
            && $mail->user->is($user);
    });
});

test('support request email renders user and shop details', function (): void {
    $user = User::factory()->create([
        'name' => 'Robin Example',
        'email' => 'robin@example.test',
    ]);

    $mail = new SupportRequestMail(
        user: $user,
        requestType: SupportRequestType::ShopRequest,
        message: 'Please add this shop.',
        shopUrl: 'https://shop.example.test/product/123',
    );

    $mail->assertSeeInHtml('Request a shop')
        ->assertSeeInHtml('Robin Example')
        ->assertSeeInHtml('robin@example.test')
        ->assertSeeInHtml('https://shop.example.test/product/123')
        ->assertSeeInText('Please add this shop.');
});

test('a user can send no more than five support messages per hour', function (): void {
    Mail::fake();
    config()->set('site.contact_email', 'support@dipcatch.test');
    $user = User::factory()->create();

    for ($messageNumber = 1; $messageNumber <= 5; $messageNumber++) {
        sendSupport($user, SupportRequestType::Feedback, "This is feedback message number {$messageNumber}.")->assertSessionHasNoErrors();
    }

    sendSupport($user, SupportRequestType::Feedback, 'This sixth message should be rate limited.')
        ->assertSessionHasErrors(['form' => 'You have sent several messages recently. Please wait before sending another.']);

    Mail::assertSent(SupportRequestMail::class, 5);
});

test('submission uses the admin email when the contact email is missing', function (): void {
    Mail::fake();
    config()->set('site.contact_email');
    config()->set('dipcatch.admin.email', 'owner@dipcatch.test');
    $user = User::factory()->create();

    sendSupport($user, SupportRequestType::Support, 'I need help changing a notification setting.')->assertSessionHasNoErrors();

    Mail::assertSent(SupportRequestMail::class, fn (SupportRequestMail $mail): bool => $mail->hasTo('owner@dipcatch.test'));
});

test('submission shows an error when no recipient is configured', function (): void {
    Mail::fake();
    config()->set('site.contact_email');
    config()->set('dipcatch.admin.email');
    $user = User::factory()->create();

    sendSupport($user, SupportRequestType::Support, 'Please help me update my account email.')
        ->assertSessionHasErrors(['form' => 'We could not send your message. Please try again in a moment.'])
        ->assertInertiaFlashMissing('toast');

    Mail::assertNothingSent();
    expect(RateLimiter::attempts('support-request:user:' . $user->id))->toBe(0);
});
