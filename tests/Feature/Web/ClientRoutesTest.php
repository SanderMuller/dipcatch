<?php declare(strict_types=1);

use Illuminate\Routing\Router;

test('every address the browser knows is the address Laravel gives that route', function (): void {
    preg_match_all("/^ {4}'([a-z0-9.-]+)': '([^']+)',$/m", (string) file_get_contents(resource_path('js/lib/routes.ts')), $matches, PREG_SET_ORDER);

    expect($matches)->not->toBeEmpty();

    $routes = resolve(Router::class)->getRoutes();
    $wrong = [];

    foreach ($matches as [, $name, $path]) {
        $route = $routes->getByName($name);

        if ($route === null || '/' . ltrim($route->uri(), '/') !== $path) {
            $wrong[$name] = $route?->uri() ?? 'no such route';
        }
    }

    expect($wrong)->toBeEmpty();
});
