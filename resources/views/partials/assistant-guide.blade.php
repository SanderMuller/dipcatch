{{-- How to connect an assistant, what to ask it, and what to do when it does
     not work. The listing in Claude's directory links here as its
     documentation, so it has to stand on its own for a guest. --}}
<div class="mt-16 grid grid-cols-1 gap-x-12 gap-y-16 lg:grid-cols-2">
    <section id="connect">
        <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Connect DipCatch to Claude') }}</h2>
        <ol class="mt-5 max-w-[64ch] list-decimal space-y-3 pl-6 text-base text-pretty text-zinc-700 marker:font-medium marker:text-brand dark:text-zinc-300">
            <li>{{ __('Create a free DipCatch account and confirm your email address.') }}</li>
            <li>{{ __('Open the Connections page in your account and choose “Connect Claude”. Claude opens with DipCatch filled in.') }}</li>
            <li>{{ __('Check that the address is :url and add the connector.', ['url' => url('/mcp')]) }}</li>
            <li>{{ __('Choose “Connect” in Claude, sign in to DipCatch and choose “Allow”.') }}</li>
            <li>{{ __('Start a new chat. Check under + and Connectors that DipCatch is on, then ask your question.') }}</li>
        </ol>
        <p class="mt-5 max-w-[64ch] text-base text-pretty text-zinc-600 dark:text-zinc-400">{{ __('Using another assistant that can connect to outside tools? Add the same address there and sign in with your DipCatch account.') }}</p>
    </section>

    <section id="examples">
        <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Questions to start with') }}</h2>
        <ul role="list" class="mt-5 max-w-[64ch] space-y-3">
            @foreach ([
                __('Track this product in DipCatch and tell me when it is under €40: [product link]'),
                __('Which shop has the best price for my cat food right now?'),
                __('How has the price of my coffee moved over the last months?'),
                __('Add this shop to my coffee in DipCatch: [product link]'),
                __('Put my coffee and my cat food on my shopping list, and show me where to buy each one.'),
            ] as $prompt)
                <li class="rounded-2xl bg-paper/80 px-5 py-3 text-base text-pretty text-zinc-700 ring-1 ring-line backdrop-blur-sm dark:text-zinc-300">{{ $prompt }}</li>
            @endforeach
        </ul>
    </section>
</div>

<section id="troubleshooting" class="mt-16">
    <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('If something does not work') }}</h2>
    <dl class="mt-6 grid gap-x-12 gap-y-6 lg:grid-cols-2">
        @foreach ([
            ['q' => __('Claude does not use DipCatch'), 'a' => __('Check under + and Connectors that DipCatch is on in this chat, and name DipCatch in your question.')],
            ['q' => __('Claude asks you to connect again'), 'a' => __('Open DipCatch in the connector settings in Claude, choose “Connect” or “Reconnect”, and allow access again.')],
            ['q' => __('DipCatch asks you to confirm your email address'), 'a' => __('Open the link in the email we sent you, then connect again from Claude.')],
            ['q' => __('DipCatch cannot read a shop page'), 'a' => __('Check that the link goes to the product itself, not to a search result. Some shops do not let us read their prices. Add another shop, or ask the assistant to keep the page as a link.')],
            ['q' => __('You have reached a limit'), 'a' => __('The free plan has a limit on products and on shops per product. Stop following a product or remove a shop, or change your plan.')],
            ['q' => __('You want to disconnect the assistant'), 'a' => __('Open the Connections page in your account and disconnect it there. It can no longer reach your products after that.')],
        ] as $problem)
            <div class="max-w-[64ch]">
                <dt class="font-semibold">{{ $problem['q'] }}</dt>
                <dd class="mt-1 text-base text-pretty text-zinc-600 dark:text-zinc-300">{{ $problem['a'] }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="mt-6 max-w-[64ch] text-base text-pretty text-zinc-600 dark:text-zinc-400">
        {{ __('Still stuck?') }}
        <a href="{{ \App\Support\MarketingUrl::to('support') }}" class="font-medium text-ink underline underline-offset-4 hover:text-brand">{{ __('Ask us for help') }}</a>
    </p>
</section>
