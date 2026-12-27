<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Billing\StartAccountTrial;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Mobile\MobileBilling;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AccountTrialController extends Controller
{
    public function __invoke(Request $request, StartAccountTrial $start): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $started = $start($user);
        } catch (LockTimeoutException $exception) {
            report($exception);

            throw ExtensionError::of(ExtensionErrorCode::TryAgainLater);
        }

        if (! $started) {
            throw ExtensionError::of(ExtensionErrorCode::NotForSale);
        }

        return response()->json(['billing' => MobileBilling::of($user)]);
    }
}
