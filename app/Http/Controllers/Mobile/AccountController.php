<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Users\DeleteUser;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Mobile\MobilePresenter;
use App\Http\Requests\Mobile\DeleteAccountRequest;
use App\Http\Requests\Mobile\UpdateAccountRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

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

    /** For good. Billing stops first: when that fails, the account stays. */
    public function destroy(DeleteAccountRequest $request, DeleteUser $delete): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $request->confirms($user)) {
            throw ExtensionError::of(ExtensionErrorCode::InvalidInput, __('That is not the e-mail address of this account.'));
        }

        try {
            $delete($user, $user);
        } catch (Throwable $exception) {
            report($exception);

            // It can also fail after the account is gone, when the billing lock is released.
            if (User::query()->whereKey($user->id)->doesntExist()) {
                return response()->noContent();
            }

            throw ExtensionError::of(ExtensionErrorCode::TryAgainLater, __('Your account could not be deleted right now. Please try again in a moment.'));
        }

        return response()->noContent();
    }
}
