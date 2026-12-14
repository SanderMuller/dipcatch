<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/**
 * Found by the id in `dipcatch.extension.oauth_client_id`, never by name:
 * anyone may register a client under any name through the MCP registration
 * endpoint.
 *
 * Public, so the extension proves itself with PKCE rather than a secret it
 * could never keep. Each browser has its own redirect: Chrome
 * `https://<extension-id>.chromiumapp.org/`, Firefox
 * `https://<hash>.extensions.allizom.org/`.
 */
#[Signature('dipcatch:extension-client {--redirect=* : Every redirect URI the client accepts}')]
#[Description('Create or update the browser extension OAuth client.')]
final class ExtensionClientCommand extends Command
{
    public const string CLIENT_NAME = 'DipCatch browser extension';

    public function handle(ClientRepository $clients): int
    {
        $redirects = array_values(array_filter((array) $this->option('redirect'), static fn (mixed $uri): bool => is_string($uri) && $uri !== ''));

        foreach ($redirects as $uri) {
            if (parse_url($uri, PHP_URL_SCHEME) !== 'https') {
                $this->error("Redirect URIs must use https: {$uri}");

                return self::FAILURE;
            }
        }

        if ($redirects === []) {
            $this->error('Pass at least one --redirect.');

            return self::FAILURE;
        }

        $configured = config('dipcatch.extension.oauth_client_id');
        $client = is_string($configured) && Str::isUuid($configured) ? Client::query()->find($configured) : null;

        if ($client instanceof Client) {
            $client->redirect_uris = $redirects;
            $client->save();
            $this->info("Updated client {$client->id}.");

            return self::SUCCESS;
        }

        $client = $clients->createAuthorizationCodeGrantClient(self::CLIENT_NAME, $redirects, confidential: false);

        $this->info("Created client {$client->id}.");
        $this->line('Set EXTENSION_OAUTH_CLIENT_ID to this id on the server, and WXT_DIPCATCH_CLIENT_ID in the extension build.');

        return self::SUCCESS;
    }
}
