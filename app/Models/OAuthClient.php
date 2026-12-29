<?php declare(strict_types=1);

namespace App\Models;

use App\Http\Extension\ExtensionScope;
use App\Http\Mobile\MobileScope;
use Illuminate\Support\Str;
use Laravel\Passport\Client;

/**
 * Binds the browser extension's scope to the extension's own client, and the
 * app's scope to the app's: no other client gets either, and each of the two
 * gets nothing else. Passport drops a scope this refuses from the token it
 * issues.
 */
final class OAuthClient extends Client
{
    public static function extensionClientId(): ?string
    {
        return self::configuredId('dipcatch.extension.oauth_client_id');
    }

    public static function mobileClientId(): ?string
    {
        return self::configuredId('dipcatch.mobile.oauth_client_id');
    }

    public function isMobileApp(): bool
    {
        return self::mobileClientId() === $this->getKey();
    }

    public function isBrowserExtension(): bool
    {
        return self::extensionClientId() === $this->getKey();
    }

    public function hasScope(string $scope): bool
    {
        $ownScope = match (true) {
            $this->isMobileApp() => MobileScope::NAME,
            $this->isBrowserExtension() => ExtensionScope::NAME,
            default => null,
        };

        $allowed = $ownScope === null
            ? ! in_array($scope, [ExtensionScope::NAME, MobileScope::NAME], strict: true)
            : $scope === $ownScope;

        return $allowed && parent::hasScope($scope);
    }

    /** Null for a value that is no uuid: Postgres refuses to compare one. */
    private static function configuredId(string $key): ?string
    {
        $id = config($key);

        return is_string($id) && Str::isUuid($id) ? strtolower($id) : null;
    }
}
