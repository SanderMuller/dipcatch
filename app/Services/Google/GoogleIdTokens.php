<?php declare(strict_types=1);

namespace App\Services\Google;

use DomainException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SensitiveParameter;
use UnexpectedValueException;

/** Checks the OpenID Connect token that Google signs its own calls to us with. */
final readonly class GoogleIdTokens
{
    public const string KEYS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    public const string ISSUER = 'https://accounts.google.com';

    private const string CACHE_KEY = 'google-id-token-keys';

    private const int CACHE_SECONDS = 3600;

    private const int TIMEOUT_SECONDS = 10;

    /**
     * Whether the token was made for this audience, on behalf of this service account.
     *
     * @throws GoogleApiFailed when Google's keys cannot be read, which says nothing about the token
     */
    public function isFrom(#[SensitiveParameter] string $token, string $audience, string $email): bool
    {
        if ($token === '' || $audience === '' || $email === '') {
            return false;
        }

        $keys = JWK::parseKeySet($this->keys(), 'RS256');

        try {
            $claims = (array) JWT::decode($token, $keys);
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException) {
            return false;
        }

        return ($claims['iss'] ?? null) === self::ISSUER
            && ($claims['aud'] ?? null) === $audience
            && ($claims['email'] ?? null) === $email
            && ($claims['email_verified'] ?? null) === true;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function keys(): array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)->get(self::KEYS_URL);
        } catch (ConnectionException $e) {
            throw new GoogleApiFailed('Google\'s signing keys are unreachable: ' . $e->getMessage(), 0, $e);
        }

        $keys = $response->json();

        if (! $response->successful() || ! is_array($keys) || ! is_array($keys['keys'] ?? null) || $keys['keys'] === []) {
            throw new GoogleApiFailed("Google answered {$response->status()} without its signing keys.", $response->status());
        }

        Cache::put(self::CACHE_KEY, $keys, self::CACHE_SECONDS);

        return $keys;
    }
}
