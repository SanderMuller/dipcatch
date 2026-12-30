<?php declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Loads the code of the signed-in pages while a worker starts. Every worker
 * loads its classes for itself, so without this the first visitor of each one
 * waits for a few hundred files, and after a deploy OPcache has yet to
 * compile them too. The old workers still answer while the new ones start,
 * so here nobody waits.
 *
 * Only the files those pages use: `tools/worker-files/collect.php` lists them
 * in `bootstrap/worker-files.json`. Loading more makes the start slower.
 */
final class LoadPageFiles
{
    public function handle(): void
    {
        try {
            /** @var array{classes: list<string>, views: list<string>} $files */
            $files = File::json(base_path('bootstrap/worker-files.json'), JSON_THROW_ON_ERROR);

            foreach ($files['classes'] as $class) {
                // Loads an interface, a trait or an enum too, and skips a name that no longer exists.
                class_exists($class);
            }

            foreach ($files['views'] as $view) {
                $this->compile(Blade::getCompiledPath(base_path($view)));
            }
        } catch (Throwable $e) {
            // The first visit then loads them; a worker that cannot start is down.
            Log::warning('Loading the page files stopped.', ['exception' => $e]);
        }
    }

    /** A view cannot be loaded without rendering it, so OPcache only keeps it ready. */
    private function compile(string $file): void
    {
        if (function_exists('opcache_get_status') && opcache_get_status(false) !== false && is_file($file) && ! opcache_is_script_cached($file)) {
            opcache_compile_file($file);
        }
    }
}
