<?php declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs where the time went in a slow request of someone signed in: the
 * database, PHP files loaded, or neither. It says which request of its worker
 * this was, because a worker's first load of a page is much slower than the
 * next one.
 *
 * The log names the route, never the address, the account or a query's values.
 *
 * Static, not container state: Octane keeps a worker's statics between
 * requests, and that is what tells the first request from the next.
 */
final class LogSlowRequests
{
    private const int SLOWEST_QUERIES = 3;

    /** Off outside a request: a queue worker would collect its queries for as long as it runs. */
    private static bool $recording = false;

    /** @var list<array{ms: float, sql: string}> */
    private static array $queries = [];

    private static int $connections = 0;

    private static int $workerRequests = 0;

    /** @var array<string, int> how often this worker has served each route */
    private static array $routeRequests = [];

    private static ?int $lastRequestAt = null;

    /** Once per application, from a service provider: a listener added per request would pile up in a worker. */
    public static function listen(): void
    {
        Event::listen(static function (QueryExecuted $query): void {
            if (self::$recording) {
                self::$queries[] = ['ms' => (float) $query->time, 'sql' => $query->sql];
            }
        });
        Event::listen(static function (ConnectionEstablished $event): void {
            self::$connections++;
        });
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        self::$queries = [];
        // Laravel opens a connection at its first query, inside that query's
        // time. A connection made earlier but not opened yet counts as new.
        self::$connections = DB::connection()->getRawPdo() instanceof Closure ? 1 : 0;
        self::$workerRequests++;
        $idleSeconds = self::$lastRequestAt === null ? null : now()->getTimestamp() - self::$lastRequestAt;
        $files = count(get_included_files());
        $compiled = self::opcacheMisses();
        $cpu = self::cpuMilliseconds();
        $startedAt = hrtime(true);
        self::$recording = true;

        try {
            $response = $next($request);
        } finally {
            self::$recording = false;
        }

        $milliseconds = (hrtime(true) - $startedAt) / 1e6;
        self::$lastRequestAt = now()->getTimestamp();
        $route = $request->route()?->getName() ?? 'unnamed';
        self::$routeRequests[$route] = (self::$routeRequests[$route] ?? 0) + 1;

        if ($milliseconds >= Config::integer('dipcatch.slow_request_ms') && Auth::guard('web')->hasUser()) {
            Log::warning('Slow request.', [
                'route' => $route,
                'method' => $request->method(),
                'ms' => (int) round($milliseconds),
                // Of the whole process, so other workers count too.
                'cpu_ms' => (int) round(self::cpuMilliseconds() - $cpu),
                ...self::queryTimes(),
                'files_loaded' => count(get_included_files()) - $files,
                'files_compiled' => $compiled === null ? null : self::opcacheMisses() - $compiled,
                'opcache' => self::opcache(),
                'worker_request' => self::$workerRequests,
                'worker_request_of_route' => self::$routeRequests[$route],
                'worker_idle_seconds' => $idleSeconds,
            ]);
        }

        return $response;
    }

    /**
     * @return array{queries: int, db_ms: int, first_query_ms: int, new_connections: int, slowest_queries: list<string>}
     */
    private static function queryTimes(): array
    {
        $slowest = self::$queries;
        usort($slowest, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);

        return [
            'queries' => count(self::$queries),
            'db_ms' => (int) round(array_sum(array_column(self::$queries, 'ms'))),
            'first_query_ms' => (int) round(self::$queries[0]['ms'] ?? 0),
            'new_connections' => self::$connections,
            'slowest_queries' => array_map(
                static fn (array $query): string => round($query['ms']) . ' ms: ' . Str::limit(Str::squish($query['sql']), 160),
                array_slice($slowest, 0, self::SLOWEST_QUERIES),
            ),
        ];
    }

    private static function cpuMilliseconds(): float
    {
        $usage = getrusage();

        return (self::number($usage, 'ru_utime.tv_sec') + self::number($usage, 'ru_stime.tv_sec')) * 1000
            + (self::number($usage, 'ru_utime.tv_usec') + self::number($usage, 'ru_stime.tv_usec')) / 1000;
    }

    /** Files OPcache had to compile since the server started, or null when it is off. */
    private static function opcacheMisses(): ?int
    {
        $status = self::opcacheStatus();

        return $status === null ? null : self::number($status['opcache_statistics'] ?? null, 'misses');
    }

    /** What OPcache has left, or null when it is off. A full one compiles files again on every request. */
    private static function opcache(): ?string
    {
        $status = self::opcacheStatus();

        if ($status === null) {
            return null;
        }

        $statistics = $status['opcache_statistics'] ?? null;

        return sprintf(
            '%d files, %d MB free, %d restarts',
            self::number($statistics, 'num_cached_scripts'),
            intdiv(self::number($status['memory_usage'] ?? null, 'free_memory'), 1024 * 1024),
            self::number($statistics, 'oom_restarts') + self::number($statistics, 'hash_restarts'),
        );
    }

    /**
     * @return array<mixed>|null
     */
    private static function opcacheStatus(): ?array
    {
        $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;

        return is_array($status) ? $status : null;
    }

    /** Zero for a figure PHP does not give: a log line must not break the page. */
    private static function number(mixed $figures, string $key): int
    {
        $value = is_array($figures) ? ($figures[$key] ?? null) : null;

        return is_int($value) ? $value : 0;
    }
}
