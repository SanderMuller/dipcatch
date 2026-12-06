<?php declare(strict_types=1);

namespace App\Http\Controllers\Extension;

use App\Http\Controllers\Controller;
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

        if (is_string($id)) {
            $token = Token::query()->find($id);
            $token?->revoke();
            $token?->refreshToken?->revoke();
        }

        return response()->noContent();
    }
}
