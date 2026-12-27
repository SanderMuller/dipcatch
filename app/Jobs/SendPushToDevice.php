<?php declare(strict_types=1);

namespace App\Jobs;

use App\Models\MobileDevice;
use App\Services\Google\FcmClient;
use App\Services\Google\GoogleApiFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sends one alert to one phone. One job per phone, so a retry for one never
 * sends the alert twice to another.
 */
#[Tries(self::ATTEMPTS)]
#[Backoff(self::WAITS)]
#[Timeout(30)]
final class SendPushToDevice implements ShouldQueue
{
    use Queueable;

    private const int ATTEMPTS = 3;

    /** Google asks for at least a minute before a first retry. */
    private const array WAITS = [60, 300];

    /** The longest delay an SQS queue takes. */
    private const int MAX_WAIT = 900;

    /** How long one kind of refusal stays quiet for a user after it was reported. */
    private const int REFUSAL_QUIET_SECONDS = 3600;

    /**
     * @param  int  $userId  Whose alert it is: the phone can change accounts while the job waits.
     * @param  array<string, mixed>  $message
     */
    public function __construct(
        public string $deviceId,
        public int $userId,
        public array $message,
    ) {}

    public function handle(FcmClient $fcm): void
    {
        $device = MobileDevice::query()->whereKey($this->deviceId)->where('user_id', $this->userId)->first();

        if (! $device instanceof MobileDevice) {
            return;
        }

        $response = $fcm->send($device->push_token, $this->message);

        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $code = FcmClient::errorCode($response);

        // Only this code says the app is gone from the phone. Another 404 is
        // about our own settings and must not delete anyone's phone.
        if ($status === 404 && $code === 'UNREGISTERED') {
            // By token: the app may have registered a new one meanwhile.
            MobileDevice::query()->whereKey($device->id)->where('push_token', $device->push_token)->delete();

            return;
        }

        $failure = new GoogleApiFailed("FCM answered {$status}" . ($code === null ? '' : " ({$code})") . " for device {$device->id}.", $status);

        if (($status === 429 || $status >= 500) && $this->attempts() < self::ATTEMPTS) {
            $wait = self::WAITS[$this->attempts() - 1];
            $this->release(clamp((int) $response->header('Retry-After'), $wait, self::MAX_WAIT));

            return;
        }

        // The same refusal comes back for each phone and each alert, and a
        // failed job mails the operator every time.
        RateLimiter::attempt(
            "fcm-refusal:{$this->userId}:{$status}:{$code}",
            maxAttempts: 1,
            callback: function () use ($failure): void {
                report($failure);
                $this->fail($failure);
            },
            decaySeconds: self::REFUSAL_QUIET_SECONDS,
        );
    }
}
