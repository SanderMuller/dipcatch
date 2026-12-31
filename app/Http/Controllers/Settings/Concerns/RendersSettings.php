<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings\Concerns;

use App\Services\TypeSafe\TypeSafeClient;
use Inertia\Inertia;
use Inertia\Response;

/** For the pages under the settings menu. */
trait RendersSettings
{
    /**
     * @param  array<string, mixed>  $props
     */
    private function settingsPage(string $page, string $title, array $props = []): Response
    {
        return Inertia::render("settings/{$page}", [
            'title' => $title,
            // The menu links to the page only where the AI features exist.
            'hasProductFeatures' => TypeSafeClient::configured(),
            ...$props,
        ]);
    }
}
