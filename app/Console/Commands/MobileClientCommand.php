<?php declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OAuthClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/**
 * Found by the id in `dipcatch.mobile.oauth_client_id`, never by name, and
 * public, for the reasons in {@see ExtensionClientCommand}.
 */
#[Signature('dipcatch:mobile-client')]
#[Description('Create or update the DipCatch app OAuth client.')]
final class MobileClientCommand extends Command
{
    public const string CLIENT_NAME = 'DipCatch app';

    /** The app's own scheme, its package name. Passport matches it exactly. */
    public const string REDIRECT_URI = 'eu.dipcatch.app://oauth';

    public function handle(ClientRepository $clients): int
    {
        $clientId = OAuthClient::mobileClientId();
        $client = $clientId === null ? null : Client::query()->find($clientId);

        if ($client instanceof Client) {
            $client->redirect_uris = [self::REDIRECT_URI];
            $client->save();
            $this->info("Updated client {$client->id}.");

            return self::SUCCESS;
        }

        $client = $clients->createAuthorizationCodeGrantClient(self::CLIENT_NAME, [self::REDIRECT_URI], confidential: false);

        $this->info("Created client {$client->id}.");
        $this->line('Set MOBILE_OAUTH_CLIENT_ID to this id on the server, and EXPO_PUBLIC_DIPCATCH_CLIENT_ID in the app build.');

        return self::SUCCESS;
    }
}
