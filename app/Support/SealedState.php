<?php declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * What the server worked out for a page and has to get back unchanged with
 * the next request: the unit a form was shown in, the results a web search is
 * judged against. Encrypted, so the browser can neither read nor edit it, and
 * bound to one account and one use.
 */
final class SealedState
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function seal(User $user, string $use, array $data): string
    {
        return Crypt::encryptString(json_encode(['use' => $use, 'user' => $user->id, 'data' => $data], JSON_THROW_ON_ERROR));
    }

    /**
     * Null for anything but a value sealed for this account and this use.
     *
     * @return array<array-key, mixed>|null
     */
    public static function open(User $user, string $use, string $sealed): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString($sealed), associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($payload) || ($payload['use'] ?? null) !== $use || ($payload['user'] ?? null) !== $user->id) {
            return null;
        }

        return is_array($payload['data'] ?? null) ? $payload['data'] : null;
    }
}
