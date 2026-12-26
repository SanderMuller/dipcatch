<?php declare(strict_types=1);

namespace App\Services\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/** Firebase Cloud Messaging, which delivers push alerts to phones. */
final readonly class FcmClient
{
    private const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const string SETTING = 'android.fcm.service_account';

    private const int TIMEOUT_SECONDS = 10;

    public function __construct(private GoogleAccessTokens $tokens) {}

    public static function configured(): bool
    {
        return filled(Config::get(self::SETTING));
    }

    /**
     * @param  array<string, mixed>  $message  A Message of the FCM v1 API, without its target.
     *
     * @throws GoogleApiFailed
     */
    public function send(#[SensitiveParameter] string $pushToken, array $message): Response
    {
        $account = GoogleServiceAccount::fromBase64(Config::string(self::SETTING), self::SETTING);

        try {
            return Http::withToken($this->tokens->for($account, self::SCOPE))
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->post("https://fcm.googleapis.com/v1/projects/{$account->projectId}/messages:send", [
                    'message' => [...$message, 'token' => $pushToken],
                ]);
        } catch (ConnectionException $e) {
            throw new GoogleApiFailed('FCM unreachable: ' . $e->getMessage(), 0, $e);
        }
    }

    /** FCM's own code for a refusal, such as UNREGISTERED, else Google's general one, such as NOT_FOUND. */
    public static function errorCode(Response $response): ?string
    {
        $details = $response->json('error.details');

        foreach (is_array($details) ? $details : [] as $detail) {
            if (is_array($detail) && is_string($detail['errorCode'] ?? null)) {
                return $detail['errorCode'];
            }
        }

        $status = $response->json('error.status');

        return is_string($status) ? $status : null;
    }
}
