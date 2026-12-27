<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

use App\Services\Google\GoogleAccessTokens;
use App\Services\Google\GoogleApiFailed;
use App\Services\Google\GoogleServiceAccount;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/** The part of the Google Play Developer API that reads and settles subscription purchases. */
final readonly class PlayDeveloperApi
{
    private const string SCOPE = 'https://www.googleapis.com/auth/androidpublisher';

    private const string SETTING = 'android.play_billing.service_account';

    private const int TIMEOUT_SECONDS = 10;

    public function __construct(private GoogleAccessTokens $tokens) {}

    /**
     * The purchase as it is now, or null when Google has none for this token:
     * a made-up token, or a subscription that ended more than 60 days ago.
     *
     * @throws GoogleApiFailed
     */
    public function subscription(#[SensitiveParameter] string $token): ?PlayPurchase
    {
        $response = $this->call(static fn (PendingRequest $http): Response => $http->get('subscriptionsv2/tokens/' . rawurlencode($token)));

        if (in_array($response->status(), [400, 404, 410], strict: true)) {
            return null;
        }

        $answer = $this->successful($response)->json();

        return is_array($answer)
            ? PlayPurchase::fromGoogle($answer)
            : throw new GoogleApiFailed('Google Play answered without a purchase.', $response->status());
    }

    /**
     * Tells Google the purchase is honoured. Without it, Google refunds the
     * purchase after three days.
     *
     * @throws GoogleApiFailed
     */
    public function acknowledge(string $productId, #[SensitiveParameter] string $token): void
    {
        $this->successful($this->call(static fn (PendingRequest $http): Response => $http
            ->withBody('{}')
            ->post('subscriptions/' . rawurlencode($productId) . '/tokens/' . rawurlencode($token) . ':acknowledge')));
    }

    /**
     * Stops the renewals; the paid period runs out and nothing is refunded.
     * Not `USER_REQUESTED_STOP_RENEWALS`: Google Play lets the person undo that
     * one, for an account that no longer exists.
     *
     * @throws GoogleApiFailed
     */
    public function cancel(#[SensitiveParameter] string $token): void
    {
        $this->successful($this->call(static fn (PendingRequest $http): Response => $http->post(
            'subscriptionsv2/tokens/' . rawurlencode($token) . ':cancel',
            ['cancellationContext' => ['cancellationType' => 'DEVELOPER_REQUESTED_STOP_PAYMENTS']],
        )));
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     */
    private function call(Closure $request): Response
    {
        $account = GoogleServiceAccount::fromBase64(Config::string(self::SETTING), self::SETTING);
        $package = rawurlencode(Config::string('android.package_name'));
        $http = Http::withToken($this->tokens->for($account, self::SCOPE))
            ->baseUrl("https://androidpublisher.googleapis.com/androidpublisher/v3/applications/{$package}/purchases")
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);

        try {
            return $request($http);
        } catch (ConnectionException) {
            // Its message holds the URL, and so the purchase token.
            throw new GoogleApiFailed('Google Play is unreachable.');
        }
    }

    private function successful(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        // Google's short code, such as PERMISSION_DENIED. Its message can hold the token.
        $status = $response->json('error.status');

        throw new GoogleApiFailed("Google Play answered {$response->status()}" . (is_string($status) ? " ({$status})." : '.'), $response->status());
    }
}
