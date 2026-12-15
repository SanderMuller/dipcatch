<?php declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Laravel\Passport\Token;

final class LiveGrant
{
    /**
     * The newest grant on this account that can use the scope now: not
     * revoked, not expired, and from a client that still works.
     */
    public static function withScope(User $user, string $scope): ?Token
    {
        return Token::query()
            ->with('client')
            ->where('user_id', $user->id)
            ->where('revoked', false)
            ->where(fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('client', fn (EloquentQueryBuilder $client): EloquentQueryBuilder => $client->where('revoked', false))
            ->latest('created_at')
            ->get()
            ->first(fn (Token $token): bool => $token->can($scope));
    }
}
