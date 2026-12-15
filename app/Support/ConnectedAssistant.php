<?php declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Laravel\Passport\Token;

final class ConnectedAssistant
{
    /**
     * The name of an assistant that can use the DipCatch tools on this
     * account now — a live grant with the MCP scope — so a hint can say "ask
     * it" rather than "connect it". Null when none can.
     */
    public static function nameFor(User $user): ?string
    {
        $token = LiveGrant::withScope($user, 'mcp:use');

        if (! $token instanceof Token) {
            return null;
        }

        return is_string($token->client?->name) && $token->client->name !== '' ? $token->client->name : __('Your assistant');
    }
}
