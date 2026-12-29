<?php declare(strict_types=1);

use App\Listeners\WarmOpcache;
use App\Livewire\Dashboard;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Symfony\Component\Process\Process;

/** @param  class-string  $class */
function fileOf(string $class): string
{
    return (string) realpath((string) new ReflectionClass($class)->getFileName());
}

it('compiles what a signed-in page needs, and leaves out what it does not', function (): void {
    $view = resource_path('views/livewire/dashboard.blade.php');
    Blade::getFacadeRoot()->compile($view);

    $files = array_map(static fn (string $file): string => (string) realpath($file), WarmOpcache::files());

    expect($files)
        ->toContain(fileOf(Dashboard::class), fileOf(Product::class), fileOf(Model::class), (string) realpath(Blade::getCompiledPath($view)))
        ->and(array_filter($files, static fn (string $file): bool => str_starts_with($file, app_path('Filament') . '/')))->toBeEmpty();
});

it('has the files in OPcache once a worker has started', function (): void {
    $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $file = realpath('app/Livewire/Dashboard.php');
        $before = opcache_is_script_cached($file);
        foreach (config('octane.listeners')[Laravel\Octane\Events\WorkerStarting::class] as $listener) {
            $app->make($listener)->handle(new Laravel\Octane\Events\WorkerStarting($app));
        }
        echo json_encode([$before, opcache_is_script_cached($file), class_exists(App\Livewire\Dashboard::class)]);
        PHP;

    $process = new Process([PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0', '-r', $script], base_path());
    $process->mustRun();

    expect($process->getOutput())->toBe('[false,true,true]');
});
