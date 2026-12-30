<?php declare(strict_types=1);

use App\Livewire\Dashboard;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

it('names only classes and views of this app that still exist', function (): void {
    /** @var array{classes: list<string>, views: list<string>} $files */
    $files = File::json(base_path('bootstrap/worker-files.json'));
    ['classes' => $classes, 'views' => $views] = $files;

    $gone = [
        ...array_filter($classes, static fn (string $class): bool => str_starts_with($class, 'App\\') && ! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)),
        ...array_filter($views, static fn (string $view): bool => str_starts_with($view, 'resources/') && ! is_file(base_path($view))),
    ];

    // Take these out of the list, or write it again with tools/worker-files/collect.php.
    expect($gone)->toBeEmpty()
        ->and($classes)->toContain(Dashboard::class)
        ->and($views)->toContain('resources/views/livewire/dashboard.blade.php');
});

it('has the page code loaded and its views compiled once a worker has started', function (): void {
    $view = resource_path('views/livewire/dashboard.blade.php');
    Blade::getFacadeRoot()->compile($view);

    $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $view = Illuminate\Support\Facades\Blade::getCompiledPath(resource_path('views/livewire/dashboard.blade.php'));
        $ready = static fn (): array => [class_exists(App\Livewire\Dashboard::class, false), opcache_is_script_cached($view)];
        $before = $ready();
        foreach (config('octane.listeners')[Laravel\Octane\Events\WorkerStarting::class] as $listener) {
            $app->make($listener)->handle(new Laravel\Octane\Events\WorkerStarting($app));
        }
        echo json_encode([$before, $ready()]);
        PHP;

    // A parallel run keeps its compiled views in a directory of its own.
    $process = new Process([PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0', '-r', $script], base_path(), ['VIEW_COMPILED_PATH' => Config::string('view.compiled')]);
    $process->mustRun();

    expect($process->getOutput())->toBe('[[false,false],[true,true]]');
});
