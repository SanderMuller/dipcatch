{{-- The page React fills. The controller's `title` prop names the page; the
     sign-in pages add a description, canonical and robots with `withViewData()`. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @viteReactRefresh
        @include('partials.head', [
            'title' => $page['props']['title'] ?? null,
            'entries' => ['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"],
        ])
        @inertiaHead
    </head>
    <body class="min-h-dvh bg-amber-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-50 print:bg-white print:text-black">
        @inertia
    </body>
</html>
