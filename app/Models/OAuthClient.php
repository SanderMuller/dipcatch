<?php declare(strict_types=1);

namespace App\Models;

use App\Http\Extension\ExtensionScope;
use Laravel\Passport\Client;

/**
 * Binds the browser extension's scope to the extension's own client: no
 * other client gets `extension:use`, and the extension gets nothing else.
 * Passport drops a scope this refuses from the token it issues.
 */
final class OAuthClient extends Client
{
    public function hasScope(string $scope): bool
    {
        $extensionClientId = config('dipcatch.extension.oauth_client_id');
        $isExtensionClient = is_string($extensionClientId) && $extensionClientId === $this->getKey();

        if ($isExtensionClient !== ($scope === ExtensionScope::NAME)) {
            return false;
        }

        return parent::hasScope($scope);
    }
}
