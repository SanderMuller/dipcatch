<?php declare(strict_types=1);

// Writes bootstrap/worker-files.json: the classes and views the signed-in pages
// use, which `LoadPageFiles` loads while an Octane worker starts.
//
//   php tools/changelog-media/seed.php screenshots
//   php tools/changelog-media/seed.php video --dashboard
//   php tools/worker-files/collect.php
//   php tools/changelog-media/seed.php screenshots --teardown
//   php tools/changelog-media/seed.php video --teardown
//
// It opens each page as those throwaway accounts in an Octane worker of its
// own, answers the pages' Livewire requests too, and lists every file they
// loaded on the way. Run it again after larger changes to these pages or a
// framework upgrade. An old list does no harm: what it misses loads on the
// first visit, and what no longer exists is skipped.

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Contracts\Client;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\WorkerStarting;
use Laravel\Octane\OctaneResponse;
use Laravel\Octane\RequestContext;
use Laravel\Octane\Worker;
use Livewire\Livewire;

$root = dirname(__DIR__, 2);
chdir($root);

// Production boots from cached routes and events, which loads fewer classes than
// reading them does. The caches go to a directory of their own.
$caches = sys_get_temp_dir() . '/dipcatch-worker-files-' . getmypid();
mkdir($caches);

foreach ([
    'APP_ROUTES_CACHE' => $caches . '/routes.php',
    'APP_EVENTS_CACHE' => $caches . '/events.php',
    'SESSION_DRIVER' => 'array',
    'CACHE_STORE' => 'array',
    'MAIL_MAILER' => 'array',
    'DEBUGBAR_ENABLED' => 'false',
] as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

register_shutdown_function(static function () use ($caches): void {
    array_map(unlink(...), glob($caches . '/*') ?: []);
    rmdir($caches);
});

foreach (['route:cache', 'event:cache'] as $command) {
    exec(escapeshellarg(PHP_BINARY) . " artisan {$command} 2>&1", $output, $status);

    if ($status !== 0) {
        fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
        exit(1);
    }
}

require $root . '/vendor/autoload.php';

$client = new class implements Client {
    public string $body = '';

    public function marshalRequest(RequestContext $context): array
    {
        return [];
    }

    public function respond(RequestContext $context, OctaneResponse $response): void
    {
        $status = $response->response->getStatusCode();
        $this->body = (string) $response->response->getContent();

        if ($status !== 200) {
            throw new RuntimeException("Answered {$status}.");
        }
    }

    public function error(Throwable $e, Application $app, Request $request, RequestContext $context): void
    {
        fwrite(STDERR, "{$request->path()}: {$e->getMessage()}" . PHP_EOL);
        exit(1);
    }
};

$factory = new class ($root) extends ApplicationFactory {
    /** @var list<string> */
    public array $filesOfTheBoot = [];

    public function createApplication(array $initialInstances = []): Application
    {
        $app = parent::createApplication($initialInstances);
        // Without the current list, or it would only ever grow.
        $app->make('events')->forget(WorkerStarting::class);
        $this->filesOfTheBoot = get_included_files();

        return $app;
    }
};

$worker = new Worker($factory, $client);
$worker->boot();
$app = $worker->application();

if (! $app->environment('local')) {
    fwrite(STDERR, 'Refusing to run: this is not a local environment.' . PHP_EOL);
    exit(1);
}

config(['queue.default' => 'null']);
Http::preventStrayRequests();
PreventRequestForgery::except(['*']);

$reader = null;
$app['events']->listen(RequestReceived::class, static function (RequestReceived $event) use (&$reader): void {
    $event->sandbox['auth']->guard('web')->setUser($reader);
});

$send = static function (Request $request) use ($worker, $client): string {
    $worker->handle($request, new RequestContext());
    $worker->operationReleased();

    return $client->body;
};

$readers = User::query()->whereIn('email', ['changelog-media-screenshots@dipcatch.test', 'changelog-media-video@dipcatch.test'])->get();

if ($readers->isEmpty()) {
    fwrite(STDERR, 'No throwaway account. Run php tools/changelog-media/seed.php screenshots first.' . PHP_EOL);
    exit(1);
}

$updateUrl = url(Livewire::getUpdateUri());
$compiledViews = (string) realpath(config('view.compiled'));

// Every address first: between two requests a worker has no application to ask.
$visits = $readers->map(static function (User $user): array {
    $product = Product::query()->where('user_id', $user->id)->firstOrFail();

    return ['user' => $user, 'pages' => [
        route('app.dashboard'),
        route('app.products.index'),
        route('app.products.show', $product),
        route('app.products.card-details', $product),
        route('app.shopping-list'),
    ]];
})->all();

foreach ($visits as ['user' => $reader, 'pages' => $pages]) {
    foreach ($pages as $page) {
        $html = $send(Request::create($page));
        preg_match_all('/<[a-z-]+\s[^>]*wire:snapshot="([^"]+)"[^>]*>/', $html, $components, PREG_SET_ORDER);

        foreach ($components as [$tag, $snapshot]) {
            // A lazy component loads; any other one refreshes, as a poll does.
            $call = preg_match('/__lazyLoad\(&#039;([^&]+)&#039;\)/', $tag, $lazy) === 1
                ? ['method' => '__lazyLoad', 'params' => [$lazy[1]]]
                : ['method' => '$refresh', 'params' => []];
            $body = json_encode(['components' => [[
                'snapshot' => html_entity_decode($snapshot, ENT_QUOTES | ENT_HTML5),
                'updates' => (object) [],
                'calls' => [[...$call, 'path' => '', 'metadata' => (object) []]],
            ]]], JSON_THROW_ON_ERROR);
            $send(Request::create($updateUrl, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_LIVEWIRE' => '1', 'HTTP_REFERER' => $page], content: $body));
        }

        echo $reader->email, ' ', parse_url($page, PHP_URL_PATH), ' ', count($components), ' components', PHP_EOL;
    }
}

/** @var array<string, string> $classmap */
$classmap = require $root . '/vendor/composer/autoload_classmap.php';
/** @var array{packages-dev: list<array{name: string}>} $lock */
$lock = json_decode((string) file_get_contents($root . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
$development = array_map(static fn (array $package): string => "{$root}/vendor/{$package['name']}/", $lock['packages-dev']);
// A worker loads the files of its boot by itself.
$loaded = array_fill_keys(array_map(realpath(...), array_diff(get_included_files(), $factory->filesOfTheBoot)), true);
$classes = [];
$views = [];

foreach ($classmap as $class => $file) {
    $file = (string) realpath($file);

    if (isset($loaded[$file]) && ! array_any($development, static fn (string $path): bool => str_starts_with($file, $path))) {
        $classes[] = $class;
    }
}

foreach (array_keys($loaded) as $file) {
    // Blade ends a compiled view with the path of its source.
    if (str_starts_with($file, $compiledViews . '/') && preg_match('/PATH (\S+) ENDPATH/', (string) file_get_contents($file), $source) === 1) {
        $views[] = str_replace($root . '/', '', $source[1]);
    }
}

sort($classes);
$views = array_values(array_unique($views));
sort($views);

file_put_contents($root . '/bootstrap/worker-files.json', json_encode(['classes' => $classes, 'views' => $views], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);

echo count($classes), ' classes, ', count($views), ' views', PHP_EOL;
