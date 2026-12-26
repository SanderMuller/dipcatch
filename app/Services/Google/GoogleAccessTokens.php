<?php declare(strict_types=1);

namespace App\Services\Google;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Access tokens for Google's APIs, for a service account: a JWT signed with
 * its key buys a token that is good for an hour.
 */
final readonly class GoogleAccessTokens
{
    public const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string GRANT = 'urn:ietf:params:oauth:grant-type:jwt-bearer';

    private const int TIMEOUT_SECONDS = 10;

    /** How long before its end a token is no longer used. */
    private const int MARGIN_SECONDS = 300;

    /** @throws GoogleApiFailed */
    public function for(GoogleServiceAccount $account, string $scope): string
    {
        // By key id, so a new key does not reuse the token of the old one.
        $cacheKey = 'google-access-token:' . hash('sha256', "{$account->clientEmail}|{$account->privateKeyId}|{$scope}");
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        [$token, $lifetime] = $this->request($account, $scope);
        Cache::put($cacheKey, $token, max(30, $lifetime - self::MARGIN_SECONDS));

        return $token;
    }

    /**
     * @return array{string, int}
     */
    private function request(GoogleServiceAccount $account, string $scope): array
    {
        $now = now()->getTimestamp();
        $assertion = JWT::encode([
            'iss' => $account->clientEmail,
            'scope' => $scope,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ], $account->privateKey, 'RS256', $account->privateKeyId);

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(self::TOKEN_URL, ['grant_type' => self::GRANT, 'assertion' => $assertion]);
        } catch (ConnectionException $e) {
            throw new GoogleApiFailed('Google sign-in unreachable: ' . $e->getMessage(), 0, $e);
        }

        $token = $response->json('access_token');
        $lifetime = $response->json('expires_in');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            // Google's short code, such as invalid_grant. Never the whole body.
            $error = $response->json('error');

            throw new GoogleApiFailed("Google sign-in answered {$response->status()}" . (is_string($error) ? " ({$error})." : '.'), $response->status());
        }

        return [$token, is_int($lifetime) ? $lifetime : 3600];
    }
}
