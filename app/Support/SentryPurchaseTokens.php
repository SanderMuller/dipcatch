<?php declare(strict_types=1);

namespace App\Support;

use Sentry\Breadcrumb;
use Sentry\Event;

/**
 * Keeps Google Play purchase tokens out of Sentry. They are part of Google's
 * URLs, and Sentry records the URL of every request this app makes.
 *
 * Named in `config/sentry.php` as `[class, method]`, because the config cache
 * cannot hold a closure.
 */
final class SentryPurchaseTokens
{
    /** The arguments of each call in the stack trace go too: a query's values are among them. */
    public static function fromError(Event $event): Event
    {
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::redact($exception->getValue()));

            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }

        return $event;
    }

    public static function fromBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        foreach (self::redacted($breadcrumb->getMetadata()) as $key => $value) {
            $breadcrumb = $breadcrumb->withMetadata((string) $key, $value);
        }

        return $breadcrumb;
    }

    public static function fromTransaction(Event $event): Event
    {
        foreach ($event->getSpans() as $span) {
            $span->setData(self::redacted($span->getData()));
            $description = $span->getDescription();

            if ($description !== null) {
                $span->setDescription(self::redact($description));
            }
        }

        return $event;
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $data
     * @return array<TKey, mixed>
     */
    private static function redacted(array $data): array
    {
        return array_map(static fn (mixed $value): mixed => is_string($value) ? self::redact($value) : $value, $data);
    }

    private static function redact(string $text): string
    {
        return preg_replace('~(androidpublisher\.googleapis\.com/\S*/tokens/)[^/:?\s]+~', '$1[token]', $text) ?? '';
    }
}
