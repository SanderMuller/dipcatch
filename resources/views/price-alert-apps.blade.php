@use('App\Support\MarketingUrl')
@use('App\Support\PriceAlertApps')

@php
    $canonical = MarketingUrl::current();
    $contactEmail = config('site.contact_email');
    $apps = PriceAlertApps::all();
    $faq = PriceAlertApps::faq();
    $title = __('The best price alert apps in the Netherlands');
    $description = PriceAlertApps::description();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth bg-canvas">
    <head>
        @include('partials.head', [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
        ])
        <x-marketing-alternates />
        {{ \App\Support\JsonLd::script(\App\Support\StructuredData::priceAlertApps($title, $description, $faq, $canonical)) }}
    </head>
    <body class="min-h-dvh bg-linear-to-br from-canvas via-canvas to-soft-blush bg-fixed text-ink antialiased">
        <div class="flex min-h-dvh flex-col">
            <x-marketing-header />

            <main class="mx-auto w-full max-w-app flex-1 px-6 pt-12 pb-20 lg:px-8">
                <h1 class="max-w-[32ch] text-4xl font-semibold tracking-tight text-balance sm:text-5xl">{{ $title }}</h1>
                <p class="mt-5 max-w-[60ch] text-lg text-pretty text-zinc-600 dark:text-zinc-300">{{ __('Which app suits you depends on what you buy. Here are nine, with what each one does and what to watch out for.') }}</p>
                <p class="mt-4 max-w-[68ch] text-base text-pretty text-zinc-600 dark:text-zinc-400">{{ __('DipCatch is ours, so we are not neutral. What we say about the other apps comes from their own websites and from articles about them. We last checked it on :date. The order is not a ranking, and we earn nothing from the links.', ['date' => PriceAlertApps::checkedOn()]) }}</p>

                <section class="mt-16">
                    <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Which one should you pick?') }}</h2>
                    <dl class="mt-5 max-w-3xl divide-y divide-ink/10 dark:divide-white/10">
                        @foreach ($apps as $app)
                            <div class="grid gap-x-6 py-3 sm:grid-cols-[3fr_2fr]">
                                <dt class="text-base text-zinc-600 dark:text-zinc-300">{{ $app['bestFor'] }}</dt>
                                <dd class="text-base font-medium"><a href="#{{ Str::slug($app['name']) }}" class="hover:text-brand">{{ $app['name'] }}</a></dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section class="mt-16">
                    <h2 id="compared" class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('All nine compared') }}</h2>
                    <div class="-mx-6 mt-3 overflow-x-auto lg:-mx-8" role="region" aria-labelledby="compared" tabindex="0">
                        <div class="inline-block min-w-full px-6 py-2 align-middle lg:px-8">
                            <table class="w-full min-w-4xl text-left text-base sm:text-sm">
                                <thead>
                                    <tr class="border-b border-ink/15 dark:border-white/15">
                                        @foreach ([__('App'), __('Where'), __('When you get an alert'), __('How'), __('Cost')] as $heading)
                                            <th scope="col" class="py-3 pr-6 font-semibold whitespace-nowrap last:pr-0">{{ $heading }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-ink/10 align-top dark:divide-white/10">
                                    @foreach ($apps as $app)
                                        <tr>
                                            <th scope="row" class="py-3 pr-6 font-medium">{{ $app['name'] }}</th>
                                            @foreach (['shops', 'alert', 'channel', 'cost'] as $column)
                                                <td class="py-3 pr-6 text-zinc-600 last:pr-0 dark:text-zinc-300">{{ $app[$column] }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="mt-16">
                    <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('The apps one by one') }}</h2>
                    <div class="mt-8 grid gap-x-12 gap-y-10 lg:grid-cols-2">
                        @foreach ($apps as $app)
                            <article id="{{ Str::slug($app['name']) }}" class="scroll-mt-24">
                                <h3 class="text-xl font-semibold">{{ $app['name'] }}@if ($app['ours']) <span class="text-base font-normal text-zinc-500 dark:text-zinc-400">({{ __('ours') }})</span>@endif</h3>
                                <p class="mt-2 max-w-[60ch] text-base text-pretty text-zinc-700 dark:text-zinc-300">{{ $app['about'] }}</p>
                                <p class="mt-3 max-w-[60ch] text-base text-pretty text-zinc-600 dark:text-zinc-400"><strong class="font-medium text-ink">{{ __('Good to know:') }}</strong> {{ $app['note'] }}</p>
                                @unless ($app['ours'])
                                    <p class="mt-3 text-base"><a href="{{ $app['url'] }}" class="font-medium text-ink underline underline-offset-4 hover:text-brand">{{ __('Go to :app', ['app' => $app['name']]) }}</a></p>
                                @endunless
                            </article>
                        @endforeach
                    </div>
                </section>

                <section class="mt-16">
                    <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('What to look for') }}</h2>
                    <ul role="list" class="mt-5 max-w-[64ch] space-y-3">
                        @foreach ([
                            __('Check that the app follows the shops where you already buy.'),
                            __('Look at when you get a message. Some apps report every offer, others wait until your own price is reached.'),
                            __('Compare the price per kilo, litre or piece when packs differ in size. A bigger pack is not always cheaper.'),
                        ] as $tip)
                            <li class="flex items-start gap-3 text-base text-pretty text-zinc-700 dark:text-zinc-300">
                                <span aria-hidden="true" class="mt-2 size-1.5 shrink-0 rounded-full bg-brand"></span>
                                <span>{{ $tip }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="mt-16">
                    <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Common questions') }}</h2>
                    <div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
                        @foreach ($faq as $item)
                            <div class="rounded-2xl bg-paper/80 p-6 ring-1 ring-line backdrop-blur-sm">
                                <h3 class="font-semibold">{{ $item['q'] }}</h3>
                                <p class="mt-2 text-pretty text-zinc-600 dark:text-zinc-300">{{ $item['a'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="mt-16 flex flex-col gap-6 rounded-2xl bg-soft-yellow/70 p-8 ring-1 ring-line backdrop-blur-sm sm:flex-row sm:items-center sm:justify-between sm:gap-10 sm:p-10 dark:bg-paper">
                    <h2 class="max-w-[30ch] text-2xl font-semibold tracking-tight text-balance">{{ __('Stop checking prices by hand.') }}</h2>
                    <a href="{{ route('register') }}" class="inline-flex shrink-0 items-center self-start sm:self-auto rounded-full bg-ink px-5 py-3 text-base font-medium text-paper shadow-md hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:text-sm dark:shadow-none">{{ __('Create a free account') }} <span aria-hidden="true" class="ml-1">&rarr;</span></a>
                </section>
            </main>

            <footer class="mx-auto w-full max-w-app px-6 pb-10 lg:px-8">
                <x-marketing-footer-links :contact-email="$contactEmail" :home="true" />
            </footer>
        </div>

        @fluxScripts
    </body>
</html>
