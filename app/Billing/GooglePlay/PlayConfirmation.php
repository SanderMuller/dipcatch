<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

/**
 * What came of a purchase the app sent in. `isNews` is true when this call
 * turned Pro on, or the app was not told of the refusal before. The person must
 * hear that even when they did not just buy something.
 */
final readonly class PlayConfirmation
{
    private function __construct(
        public string $result,
        public ?string $message = null,
        public bool $isNews = false,
    ) {}

    /** The values are part of the app's API; a refusal is an error there. */
    public const string PRO = 'pro';

    public const string PENDING = 'pending';

    public const string NONE = 'none';

    public const string REFUSED = 'refused';

    public static function pro(bool $isNews): self
    {
        return new self(self::PRO, __('Pro is on.'), $isNews);
    }

    public static function pending(): self
    {
        return new self(self::PENDING, __('Google Play is still processing the payment. Pro starts when it completes.'));
    }

    /** Known, and it gives nothing now: ended, on hold or paused. */
    public static function none(): self
    {
        return new self(self::NONE);
    }

    public static function refused(string $message, bool $isNews = false): self
    {
        return new self(self::REFUSED, $message, $isNews);
    }

    public function isRefused(): bool
    {
        return $this->result === self::REFUSED;
    }

    /** For a call that does not follow a purchase the person just made. */
    public function withoutOldNews(): self
    {
        return $this->isNews ? $this : new self($this->result);
    }
}
