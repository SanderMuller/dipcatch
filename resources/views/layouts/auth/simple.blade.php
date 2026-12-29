@use('App\Http\Mobile\AppSignIn')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', [
            'title' => $title ?? null,
            'description' => $description ?? null,
            'canonical' => $canonical ?? null,
            'robots' => $robots ?? null,
        ])
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                {{-- No link during a sign-in from the app: home leads to the price of Pro. --}}
                @php
                    $homeUrl = AppSignIn::pendingUrl() === null ? route('home') : null;
                @endphp
                <{{ $homeUrl === null ? 'div' : 'a' }} @if ($homeUrl !== null) href="{{ $homeUrl }}" wire:navigate @endif class="flex flex-col items-center gap-2 font-medium">
                    <span class="flex h-9 w-9 mb-1 items-center justify-center rounded-md">
                        <x-app-logo-icon class="size-9 fill-current text-black dark:text-white" />
                    </span>
                    <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                </{{ $homeUrl === null ? 'div' : 'a' }}>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
