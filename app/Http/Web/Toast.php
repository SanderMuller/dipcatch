<?php declare(strict_types=1);

namespace App\Http\Web;

use Inertia\Inertia;

/**
 * A short message on the page that follows. `resources/js/lib/toast.ts` shows
 * it.
 */
final readonly class Toast
{
    public static function success(string $text, ?string $heading = null): void
    {
        self::flash(array_filter(['variant' => 'success', 'heading' => $heading, 'text' => $text], is_string(...)));
    }

    public static function info(string $text, ?string $heading = null): void
    {
        self::flash(array_filter(['variant' => 'info', 'heading' => $heading, 'text' => $text], is_string(...)));
    }

    /** Stays until it is dismissed: it says why what someone came to do did not happen. */
    public static function warning(string $text, ?string $heading = null): void
    {
        self::flash([...array_filter(['variant' => 'warning', 'heading' => $heading, 'text' => $text], is_string(...)), 'persistent' => true]);
    }

    /** `$persistent` keeps it until it is dismissed: for a failure that stops what someone came to do. */
    public static function danger(string $text, ?string $heading = null, bool $persistent = false): void
    {
        self::flash([
            ...array_filter(['variant' => 'danger', 'heading' => $heading, 'text' => $text], is_string(...)),
            ...($persistent ? ['persistent' => true] : []),
        ]);
    }

    /**
     * A message with one button, "Undo", that sends the request which takes
     * the change back.
     *
     * @param  'post'|'put'|'patch'|'delete'  $method
     * @param  array<string, string>  $data
     */
    public static function withAction(string $text, string $label, string $method, string $url, array $data = []): void
    {
        self::flash(['variant' => 'success', 'text' => $text, 'action' => ['label' => $label, 'method' => $method, 'url' => $url, 'data' => $data]]);
    }

    /**
     * @param  array<string, mixed>  $toast
     */
    private static function flash(array $toast): void
    {
        Inertia::flash('toast', $toast);
    }
}
