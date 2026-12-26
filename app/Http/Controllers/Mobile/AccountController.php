<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Mobile\MobilePresenter;
use App\Http\Requests\Mobile\UpdateAccountRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AccountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(MobilePresenter::account($user));
    }

    public function update(UpdateAccountRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill(['notify_via_filament' => $request->safe()->boolean('store_alerts')])->save();

        return response()->json(MobilePresenter::account($user));
    }
}
