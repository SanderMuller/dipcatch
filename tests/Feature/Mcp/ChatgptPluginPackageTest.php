<?php declare(strict_types=1);

use App\Mcp\Servers\DipCatchServer;
use Laravel\Mcp\Server\Attributes\Name;

/**
 * The package uploaded to OpenAI's directory, checked against the limits in
 * its submission docs. Nothing else fails when a tool named here is renamed.
 *
 * @return array<array-key, mixed>
 */
function chatgptPlugin(string $file): array
{
    $decoded = json_decode((string) file_get_contents(base_path('chatgpt-plugin/' . $file)), true, 512, JSON_THROW_ON_ERROR);

    return is_array($decoded) ? $decoded : throw new RuntimeException($file . ' is not an object');
}

it('stays within the length limits of the listing', function (): void {
    $plugin = chatgptPlugin('plugin.json');

    foreach (['displayName' => 30, 'shortDescription' => 30, 'longDescription' => 4000, 'developerName' => 80] as $field => $max) {
        $value = data_get($plugin, ['extensions', 'com.openai', 'interface', $field]);

        expect($value)->toBeString()->not->toBeEmpty()
            ->and(mb_strlen(is_string($value) ? $value : ''))->toBeLessThanOrEqual($max, $field);
    }

    $prompts = data_get($plugin, ['extensions', 'com.openai', 'interface', 'defaultPrompt']);
    $subtitle = data_get($plugin, ['extensions', 'com.openai', 'publication', 'translations', 'nl-NL', 'subtitle']);

    expect($prompts)->toBeArray()->toHaveCount(3)
        ->and(mb_strlen(is_string($subtitle) ? $subtitle : ''))->toBeBetween(1, 30);

    foreach (is_array($prompts) ? $prompts : [] as $prompt) {
        expect(mb_strlen(is_string($prompt) ? $prompt : ''))->toBeBetween(1, 128);
    }
});

it('carries five positive and three negative cases, and names only tools that exist', function (): void {
    $cases = data_get(chatgptPlugin('plugin.json'), ['extensions', 'com.openai', 'review', 'test_cases']);

    $tools = new ReflectionClass(DipCatchServer::class)->getDefaultProperties()['tools'] ?? [];
    $names = [];

    foreach (is_array($tools) ? $tools : [] as $tool) {
        if (is_string($tool) && class_exists($tool)) {
            $names[] = new ReflectionClass($tool)->getAttributes(Name::class)[0]->newInstance()->value;
        }
    }

    $positive = data_get($cases, 'positive');

    expect($positive)->toBeArray()->toHaveCount(5)
        ->and(data_get($cases, 'negative'))->toBeArray()->toHaveCount(3);

    foreach (is_array($positive) ? $positive : [] as $case) {
        $triggered = data_get($case, 'tools_triggered');

        foreach (explode(', ', is_string($triggered) ? $triggered : '') as $name) {
            expect($names)->toContain($name);
        }
    }
});

it('points at the server and the sign-in addresses this app serves', function (): void {
    $server = data_get(chatgptPlugin('mcp.json'), 'mcpServers.dipcatch');
    $auth = data_get($server, ['extensions', 'com.openai', 'auth']);

    $discovery = $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
    $path = static fn (mixed $url): string => is_string($url) ? (string) parse_url($url, PHP_URL_PATH) : '';

    expect(data_get($server, 'url'))->toBe('https://dipcatch.eu/mcp')
        ->and($path(data_get($auth, 'authorizationUrl')))->toBe($path($discovery->json('authorization_endpoint')))
        ->and($path(data_get($auth, 'tokenUrl')))->toBe($path($discovery->json('token_endpoint')))
        ->and($path(data_get($auth, 'registrationUrl')))->toBe($path($discovery->json('registration_endpoint')))
        ->and(data_get($auth, 'baseScopes'))->toBe(['mcp:use']);
});

it('ships a square logo', function (): void {
    $size = getimagesize(base_path('chatgpt-plugin/assets/logo.png'));

    expect($size)->toBeArray()
        ->and($size[0] ?? null)->toBe($size[1] ?? null)
        ->and($size[0] ?? 0)->toBeBetween(48, 4096);
});
