@use('App\Support\MarketingUrl')

@php
    $page = MarketingUrl::page();
    $authed = auth()->check();
    // The three questions a visitor asks before signing up: does it work with
    // my shop, what does it cost, and what happens when something goes wrong.
    // Every other informational page stays in the footer, where a reader looks
    // once they are already interested.
    $links = [
        ['label' => __('Shops'), 'href' => MarketingUrl::to('shops'), 'current' => in_array($page, ['shops', 'shop'], true)],
        ['label' => __('Pricing'), 'href' => MarketingUrl::to('pricing'), 'current' => $page === 'pricing'],
        ['label' => __('Help'), 'href' => MarketingUrl::to('support'), 'current' => $page === 'support'],
    ];
@endphp

<header
    {{-- A permanent hairline rather than one that appears on scroll: the
         blur already separates the bar, and a scroll-driven border would
         depend on a scroll event this page cannot be shown to receive. --}}
    class="sticky top-0 z-50 border-b border-zinc-900/5 bg-canvas/80 backdrop-blur-md dark:border-white/10"
>
    <div class="mx-auto flex w-full max-w-app items-center justify-between gap-3 px-6 py-4 lg:px-8">
        <div class="flex items-center gap-6">
            <a href="{{ MarketingUrl::to('home') }}" aria-label="{{ __('Homepage') }}" class="flex shrink-0 items-center gap-2 font-semibold">
                <span class="flex aspect-square size-8 items-center justify-center rounded-xl bg-white p-0.5 dark:bg-white">
                    <x-app-logo-icon class="size-7" />
                </span>
                <span>{{ config('app.name') }}</span>
            </a>

            <nav class="hidden items-center gap-1 md:flex" aria-label="{{ __('Main') }}">
                @foreach ($links as $link)
                    <a
                        href="{{ $link['href'] }}"
                        @if ($link['current']) aria-current="page" @endif
                        @class([
                            'rounded-full px-3 py-1.5 text-sm font-medium transition',
                            'bg-white/70 text-zinc-900 dark:bg-zinc-900/70 dark:text-zinc-100' => $link['current'],
                            'text-zinc-600 hover:bg-white/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-900/70 dark:hover:text-zinc-100' => ! $link['current'],
                        ])
                    >{{ $link['label'] }}</a>
                @endforeach
            </nav>
        </div>

        <div class="flex items-center gap-2 sm:gap-3">
            <div class="hidden items-center gap-2 sm:gap-3 md:flex">
                <x-marketing-header.language />
                <x-appearance-toggle />
            </div>

            @guest
                <a href="{{ route('login') }}" class="hidden whitespace-nowrap px-2 py-1.5 text-sm font-medium text-zinc-600 hover:text-zinc-900 md:inline-flex dark:text-zinc-400 dark:hover:text-zinc-100">{{ __('Sign in') }}</a>
            @endguest

            <a
                href="{{ $authed ? url('/app') : route('register') }}"
                class="whitespace-nowrap rounded-full bg-ink px-3 py-1.5 text-sm font-medium text-paper hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4"
            >{{ $authed ? __('Open app') : __('Create account') }}</a>

            <button
                type="button"
                aria-expanded="false"
                aria-controls="marketing-menu"
                data-menu-button
                class="group/menu relative -mr-1 flex size-9 items-center justify-center rounded-full text-zinc-600 hover:bg-white/70 hover:text-zinc-900 md:hidden dark:text-zinc-400 dark:hover:bg-zinc-900/70 dark:hover:text-zinc-100"
            >
                <span class="sr-only group-aria-expanded/menu:hidden">{{ __('Menu') }}</span>
                <span class="sr-only hidden group-aria-expanded/menu:block">{{ __('Close menu') }}</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" class="size-5" aria-hidden="true">
                    <path class="group-aria-expanded/menu:hidden" d="M3 6h14M3 10h14M3 14h14" />
                    <path class="hidden group-aria-expanded/menu:block" d="M5 5l10 10M15 5L5 15" />
                </svg>
                {{-- Keeps the touch target at 48px without growing the bar. --}}
                <span class="absolute top-1/2 left-1/2 size-[max(100%,3rem)] -translate-1/2 pointer-fine:hidden" aria-hidden="true"></span>
            </button>
        </div>
    </div>

    <div
        id="marketing-menu"
        hidden
        class="md:hidden"
    >
        <div class="mx-auto flex w-full max-w-app flex-col gap-1 px-6 py-4 lg:px-8">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" @if ($link['current']) aria-current="page" @endif class="rounded-xl px-3 py-2.5 text-base font-medium text-zinc-700 hover:bg-white/70 dark:text-zinc-300 dark:hover:bg-zinc-900/70">{{ $link['label'] }}</a>
            @endforeach

            @guest
                <a href="{{ route('login') }}" class="rounded-xl px-3 py-2.5 text-base font-medium text-zinc-700 hover:bg-white/70 dark:text-zinc-300 dark:hover:bg-zinc-900/70">{{ __('Sign in') }}</a>
            @endguest

            <div class="mt-3 flex items-center justify-between border-t border-zinc-200/70 pt-4 dark:border-zinc-800/70">
                <x-marketing-header.language />
                <x-appearance-toggle name="appearance-menu" />
            </div>
        </div>
    </div>
</header>
