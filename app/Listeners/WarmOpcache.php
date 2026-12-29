<?php declare(strict_types=1);

namespace App\Listeners;

use FilesystemIterator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Compiles the files a signed-in page needs while a new worker starts. A
 * deploy starts with an empty OPcache, and the first visitor after it waited
 * for about 400 files to compile. The old workers still answer while the new
 * ones start, so here nobody waits.
 *
 * Only what those pages use, not all of vendor: a full OPcache stops caching,
 * and every request after that is slower.
 */
final class WarmOpcache
{
    /** Left free for the files this list does not name. */
    private const int KEEP_FREE_BYTES = 32 * 1024 * 1024;

    /** Read through the command line, the queue or the admin panel, not on a visitor's page. */
    private const array SKIPPED_APP_DIRECTORIES = ['Console', 'Filament', 'Jobs', 'Mcp', 'PriceAdapters'];

    private const string VENDOR_CLASSES = '/^(Livewire|Brick\\\\Math|SanderMuller\\\\FluentValidation|Illuminate\\\\(Auth|Cache|Contracts|Cookie|Database\\\\(Concerns|Eloquent|Query)|Notifications|Pagination|Redis|Routing|Session|Translation|Validation|View))\\\\(?!.*(Console|Factories|Test))/';

    public function handle(): void
    {
        if (! function_exists('opcache_get_status') || ! is_array($status = opcache_get_status(false))) {
            return;
        }

        try {
            foreach (self::files() as $index => $file) {
                if ($index % 100 === 0) {
                    $status = opcache_get_status(false);
                }

                if (! is_array($status) || $status['memory_usage']['free_memory'] < self::KEEP_FREE_BYTES) {
                    return;
                }

                if (! opcache_is_script_cached($file)) {
                    @opcache_compile_file($file);
                }
            }
        } catch (Throwable $e) {
            // A cold cache is only slow; a worker that cannot start is down.
            Log::warning('OPcache warm-up stopped.', ['exception' => $e]);
        }
    }

    /**
     * @return list<string>
     */
    public static function files(): array
    {
        return [...self::appFiles(), ...self::viewFiles(), ...self::vendorFiles()];
    }

    /**
     * @return list<string>
     */
    private static function appFiles(): array
    {
        $skipped = array_map(static fn (string $directory): string => app_path($directory) . DIRECTORY_SEPARATOR, self::SKIPPED_APP_DIRECTORIES);

        return array_values(array_filter(
            self::phpFilesIn(app_path()),
            static fn (string $file): bool => ! array_any($skipped, static fn (string $directory): bool => str_starts_with($file, $directory)),
        ));
    }

    /**
     * The app's own compiled views and Flux's, without its hundreds of icons.
     *
     * @return list<string>
     */
    private static function viewFiles(): array
    {
        return array_values(array_filter(self::phpFilesIn(Config::string('view.compiled')), static function (string $file): bool {
            // Blade ends a compiled view with the path of its source.
            if (preg_match('/PATH (\S+) ENDPATH/', (string) file_get_contents($file), $matches) !== 1) {
                return false;
            }

            return ! str_contains($matches[1], '/vendor/')
                || (str_contains($matches[1], '/vendor/livewire/flux') && ! str_contains($matches[1], '/flux/icon/'));
        }));
    }

    /**
     * @return list<string>
     */
    private static function vendorFiles(): array
    {
        $path = base_path('vendor/composer/autoload_classmap.php');

        if (! is_file($path)) {
            return [];
        }

        /** @var array<string, string> $classes */
        $classes = require $path;

        return array_values(array_filter($classes, static fn (string $class): bool => preg_match(self::VENDOR_CLASSES, $class) === 1, ARRAY_FILTER_USE_KEY));
    }

    /**
     * @return list<string>
     */
    private static function phpFilesIn(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
