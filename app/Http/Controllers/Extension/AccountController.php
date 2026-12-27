<?php declare(strict_types=1);

namespace App\Http\Controllers\Extension;

use App\Http\Controllers\Controller;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Token;

final class AccountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $entitlements = $user->entitlements();

        return response()->json([
            'name' => $user->name,
            'plan' => $user->plan()->value,
            'product_count' => $user->products()->count(),
            'max_products' => $entitlements->maxProducts(),
            'pricing_url' => route('pricing'),
            'add_product_url' => route('app.products.create', ['mode' => 'manual']),
        ]);
    }

    public function destroyToken(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();

        $id = $current instanceof AccessToken ? $current->oauth_access_token_id : null;
        $token = is_string($id) ? Token::query()->with('client')->find($id) : null;

        if ($token instanceof Token) {
            $token->revoke();
            $token->refreshToken?->revoke();
            $this->forgetPhones($user, $token);
        }

        return response()->noContent();
    }

    /**
     * The app removes its own phone before it signs out, but that request can
     * fail. A token does not name its phone, so the phones go when no sign-in
     * of the app is left.
     */
    private function forgetPhones(User $user, Token $token): void
    {
        if (! $token->client instanceof OAuthClient || ! $token->client->isMobileApp()) {
            return;
        }

        $signedInElsewhere = Token::query()
            ->where('user_id', $user->id)
            ->where('client_id', $token->client->getKey())
            ->where('revoked', false)
            ->exists();

        if (! $signedInElsewhere) {
            $user->mobileDevices()->delete();
        }
    }
}
