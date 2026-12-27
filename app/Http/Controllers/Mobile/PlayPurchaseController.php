<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Billing\ConfirmPlayPurchase;
use App\Billing\GooglePlay\PlayBillingGate;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Mobile\MobileBilling;
use App\Http\Requests\Mobile\ConfirmPlayPurchaseRequest;
use App\Models\User;
use App\Services\Google\GoogleApiFailed;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;

/** The app sends in what was bought in Google Play. */
final class PlayPurchaseController extends Controller
{
    public function __invoke(ConfirmPlayPurchaseRequest $request, ConfirmPlayPurchase $confirm): JsonResponse
    {
        // Not `isOpenFor()`: what is paid for is confirmed, also after the sale closed.
        if (! PlayBillingGate::isConfigured()) {
            throw ExtensionError::of(ExtensionErrorCode::NotForSale);
        }

        /** @var User $user */
        $user = $request->user();
        $input = $request->safe();

        try {
            $confirmation = $confirm($user, $input->string('purchase_token')->toString(), $input->boolean('recovery'));
        } catch (GoogleApiFailed|LockTimeoutException $exception) {
            report($exception);

            throw ExtensionError::of(ExtensionErrorCode::TryAgainLater);
        }

        if ($confirmation->isRefused()) {
            // Empty when there is nothing new to tell.
            throw ExtensionError::of(ExtensionErrorCode::PurchaseRefused, $confirmation->message ?? '');
        }

        return response()->json([
            'result' => $confirmation->result,
            'message' => $confirmation->message,
            // Read again: the purchase may have just turned Pro on.
            'billing' => MobileBilling::of($user->refresh()),
        ]);
    }
}
