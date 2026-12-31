<?php declare(strict_types=1);

use App\Enums\AiPromptPlace;
use App\Http\Web\AiPromptPresenter;
use App\Models\Product;
use App\Models\User;

beforeEach(function (): void {
    config()->set('services.typesafe.key', 'test-key');
});

/**
 * @param  array<model-property<User>, mixed>  $attributes
 */
function proAccountWithAi(array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    subscribeUser($user);

    return $user->refresh();
}

/**
 * The prompt a new page shows at this place.
 *
 * @return array<string, string>|null
 */
function promptOnNewPage(AiPromptPlace $place, User $user): ?array
{
    app()->forgetScopedInstances();

    return AiPromptPresenter::at($place, $user);
}

test('a Pro account with the feature off is offered it, and one click switches it on', function (): void {
    $user = proAccountWithAi();

    expect(promptOnNewPage(AiPromptPlace::AddShop, $user))->toMatchArray([
        'place' => 'add_shop',
        'feature' => 'shop_checks',
        'heading' => 'Shop checks come with your Pro plan.',
        'text' => AiPromptPlace::AddShop->text(),
    ]);

    $this->actingAs($user)->post(route('app.ai-prompts.switch-on', 'add_shop'))->assertRedirect();

    expect($user->refresh()->shop_checks)->toBeTrue()
        ->and($user->auto_categories)->toBeFalse()
        ->and(promptOnNewPage(AiPromptPlace::AddShop, $user))->toBeNull();
});

test('nothing is offered to a free account, an account that has it on, or one that said not now here lately', function (User $user): void {
    expect(promptOnNewPage(AiPromptPlace::AddShop, $user))->toBeNull();
})->with([
    'free account' => fn (): User => User::factory()->create(),
    'already on' => fn (): User => proAccountWithAi(['shop_checks' => true]),
    'said not now here' => fn (): User => proAccountWithAi(['ai_prompt_dismissals' => ['add_shop' => now()->subDays(29)->toIso8601String()]]),
]);

test('not now hides only that place, and only for 30 days', function (): void {
    $user = proAccountWithAi();
    $this->actingAs($user)->post(route('app.ai-prompts.dismiss', 'add_shop'))->assertNoContent();
    $user->refresh();

    expect(promptOnNewPage(AiPromptPlace::AddShop, $user))->toBeNull()
        ->and(promptOnNewPage(AiPromptPlace::PackSize, $user))->not->toBeNull()
        ->and($user->shop_checks)->toBeFalse();

    $this->travel(AiPromptPlace::QUIET_DAYS + 1)->days();

    expect(promptOnNewPage(AiPromptPlace::AddShop, $user))->not->toBeNull();
});

test('a second not now keeps the first place quiet', function (): void {
    $user = proAccountWithAi();
    $this->actingAs($user);

    $this->post(route('app.ai-prompts.dismiss', 'add_shop'))->assertNoContent();
    $this->post(route('app.ai-prompts.dismiss', 'pack_size'))->assertNoContent();

    expect(promptOnNewPage(AiPromptPlace::AddShop, $user->refresh()))->toBeNull();
});

test('a quiet place does not take the page\'s one prompt for the feature', function (): void {
    $user = proAccountWithAi(['ai_prompt_dismissals' => ['shop_suggestions' => now()->toIso8601String()]]);

    expect(promptOnNewPage(AiPromptPlace::ShopSuggestions, $user))->toBeNull()
        ->and(AiPromptPresenter::at(AiPromptPlace::PackSize, $user))->not->toBeNull();
});

test('a page offers each feature once', function (): void {
    $user = proAccountWithAi();
    Product::factory()->for($user)->create(['category' => null]);

    expect(promptOnNewPage(AiPromptPlace::ShopSuggestions, $user))->not->toBeNull()
        ->and(AiPromptPresenter::at(AiPromptPlace::PackSize, $user))->toBeNull()
        ->and(AiPromptPresenter::at(AiPromptPlace::ProductCategory, $user))->not->toBeNull();
});

test('a free account cannot switch it on, while a click on a prompt left open in another tab still counts', function (): void {
    $free = User::factory()->create();
    $this->actingAs($free)->post(route('app.ai-prompts.switch-on', 'add_shop'))->assertForbidden();
    expect($free->refresh()->shop_checks)->toBeFalse();

    $pro = proAccountWithAi(['ai_prompt_dismissals' => ['add_shop' => now()->toIso8601String()]]);
    $this->actingAs($pro)->post(route('app.ai-prompts.switch-on', 'add_shop'))->assertRedirect();
    expect($pro->refresh()->shop_checks)->toBeTrue();
});

test('the categories prompt waits until there is a product without a category', function (): void {
    $user = proAccountWithAi();

    expect(promptOnNewPage(AiPromptPlace::ProductList, $user))->toBeNull();

    Product::factory()->for($user)->create(['category' => null]);

    expect(promptOnNewPage(AiPromptPlace::ProductList, $user))->not->toBeNull();
});

test('an unknown place has no endpoint', function (): void {
    $this->actingAs(proAccountWithAi())->post('/app/ai-prompts/everywhere/switch-on')->assertNotFound();
});
