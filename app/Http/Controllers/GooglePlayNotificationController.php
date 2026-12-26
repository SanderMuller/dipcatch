<?php declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\HandlePlayPurchase;
use App\Services\Google\GoogleIdTokens;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;

/**
 * Google Play says that something happened to a subscription. Only the purchase
 * token is taken from it: how the purchase stands is always asked from Google.
 *
 * Google sends a message again until it gets a 2xx answer, so one this app can
 * do nothing with gets one too.
 */
final class GooglePlayNotificationController extends Controller
{
    /** A subscription in `voidedPurchaseNotification.productType`; 2 is a one-time product. */
    private const int VOIDED_SUBSCRIPTION = 1;

    public function __invoke(Request $request, GoogleIdTokens $tokens): Response
    {
        abort_unless($tokens->isFrom(
            (string) $request->bearerToken(),
            Config::string('android.play_billing.rtdn_audience'),
            Config::string('android.play_billing.rtdn_service_account'),
        ), 401);

        $token = self::purchaseToken($request->getContent());

        if ($token !== null) {
            dispatch(new HandlePlayPurchase($token));
        }

        return response()->noContent();
    }

    private static function purchaseToken(string $body): ?string
    {
        $data = data_get(json_decode($body, associative: true), 'message.data');
        $notification = is_string($data) ? json_decode((string) base64_decode($data, strict: true), associative: true) : null;

        if (! is_array($notification) || ($notification['packageName'] ?? null) !== Config::string('android.package_name')) {
            return null;
        }

        $token = data_get($notification, 'voidedPurchaseNotification.productType') === self::VOIDED_SUBSCRIPTION
            ? data_get($notification, 'voidedPurchaseNotification.purchaseToken')
            : data_get($notification, 'subscriptionNotification.purchaseToken');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
