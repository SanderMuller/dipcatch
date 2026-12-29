<div class="min-w-0 flex-1">
    {{-- A search field is the centre of the header, as on a shop site. It is a
         button, not an input: the palette modal owns the real input. --}}
    <flux:modal.trigger name="app-command" shortcut="cmd.k">
        <button
            type="button"
            class="hidden w-full items-center gap-3 rounded-full bg-white/70 px-5 py-2.5 text-start text-[0.9375rem] text-zinc-500 ring-1 ring-zinc-900/5 transition hover:bg-white sm:flex dark:bg-zinc-900/70 dark:text-zinc-400 dark:ring-white/10 dark:hover:bg-zinc-900"
            data-test="app-search-bar"
        >
            <flux:icon.magnifying-glass class="size-5 shrink-0" />
            <span class="truncate">{{ __('Search pages, products and shops…') }}</span>
        </button>
    </flux:modal.trigger>

    <flux:modal.trigger name="app-command">
        <flux:button variant="ghost" icon="magnifying-glass" :aria-label="__('Search')" class="sm:hidden" />
    </flux:modal.trigger>

    <flux:modal name="app-command" variant="bare" class="my-[12vh] max-h-screen w-full max-w-[30rem] overflow-y-hidden">
        <flux:command class="inline-flex max-h-[76vh] flex-col border-none shadow-lg">
            {{-- Pages filter in the browser. Products, shops and categories are
                 searched on the server from two letters, so an old product is
                 found too; a keystroke renders only the results island. --}}
            <flux:command.input :placeholder="__('Search pages, products and shops…')" :aria-label="__('Search pages, products and shops')" wire:model.live.debounce.120ms="search" wire:island="results" closable autofocus autocomplete="off" data-1p-ignore />
            {{-- `flux:command.items` itself, without its fixed "No results found":
                 Flux decides that line on typing, before the products arrive
                 from the server. The observer follows the options shown, and a
                 search that stays empty for a moment is logged, once per term
                 per page; the server checks the products again. --}}
            <ui-options
                class="overflow-y-auto overscroll-y-none bg-white p-[.3125rem] dark:bg-zinc-700"
                data-flux-command-items
                x-data="{
                    logged: new Set(),
                    timer: null,
                    observer: null,
                    loadingObserver: null,
                    heightTimer: null,
                    holdHeight: null,
                    noMatches: false,
                    init() {
                        const input = this.$el.parentElement.querySelector('input');
                        {{-- Hold the list's height from a keystroke until the results
                             arrive, at most 3 s: the pages filter at once, and the
                             list would shrink and grow again. Capture runs before
                             Flux filters the pages on the same event. --}}
                        this.holdHeight = () => {
                            this.$el.style.minHeight = this.$el.offsetHeight + 'px';
                            clearTimeout(this.heightTimer);
                            this.heightTimer = setTimeout(() => this.$el.style.minHeight = '', 3000);
                        };
                        this.$el.parentElement.addEventListener('input', this.holdHeight, true);
                        this.loadingObserver = new MutationObserver(() => {
                            if (! input.hasAttribute('data-loading')) {
                                this.$el.style.minHeight = '';
                            }
                        });
                        this.loadingObserver.observe(input, { attributes: true, attributeFilter: ['data-loading'] });

                        this.observer = new MutationObserver(() => {
                            this.noMatches = ! [...this.$el.querySelectorAll('ui-option')].some((option) => ! option.hasAttribute('data-hidden'));
                            this.$el.parentElement.querySelector('[data-test=command-empty]').hidden = ! this.noMatches;
                            clearTimeout(this.timer);
                            this.timer = setTimeout(() => {
                                const term = (this.$wire.search ?? '').trim().toLowerCase();

                                if (this.noMatches && term.length >= 3 && ! this.logged.has(term)) {
                                    this.logged.add(term);
                                    this.$wire.logEmptySearch(term);
                                }
                            }, 1500);
                        });
                        this.observer.observe(this.$el, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-hidden'] });
                    },
                    {{-- A page change through the palette removes this element,
                         but an observer and a timer outlive it, and then run
                         without its scope. --}}
                    destroy() {
                        this.observer?.disconnect();
                        this.loadingObserver?.disconnect();
                        this.$el.parentElement?.removeEventListener('input', this.holdHeight, true);
                        clearTimeout(this.timer);
                        clearTimeout(this.heightTimer);
                    },
                }"
            >
                {{-- app.css hides an empty group and draws the line between groups. --}}
                <div role="group" aria-labelledby="command-group-pages" data-command-group data-test="command-group-pages">
                    <div id="command-group-pages" class="px-2 pt-2 pb-1 text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ __('Pages') }}</div>
                    <flux:command.item icon="home" :href="route('app.dashboard')" wire:navigate keywords="home overview start trips week">
                        {{ __('Dashboard') }}
                    </flux:command.item>
                    <flux:command.item icon="shopping-bag" :href="route('app.products.index')" wire:navigate keywords="tracked list all watch">
                        {{ __('Products') }}
                    </flux:command.item>
                    <flux:command.item icon="list-bullet" :href="route('app.shopping-list')" wire:navigate keywords="groceries boodschappen buy print">
                        {{ __('Shopping list') }}
                    </flux:command.item>
                    <flux:command.item icon="chart-bar" :href="route('app.stats')" wire:navigate keywords="savings statistics chart history month alerts sent">
                        {{ __('Stats') }}
                    </flux:command.item>
                    <flux:command.item icon="plus" :href="route('app.products.create')" wire:navigate keywords="add new product link url watch follow">
                        {{ __('Track a product') }}
                    </flux:command.item>
                    <flux:command.item icon="pencil-square" :href="route('app.products.create', ['mode' => 'manual'])" wire:navigate keywords="manual by hand without link no url custom">
                        {{ __('Add a product by hand') }}
                    </flux:command.item>
                    <flux:command.item icon="credit-card" :href="route('app.billing')" wire:navigate keywords="pro upgrade subscription payment invoice stripe plan price">
                        {{ __('Plan & billing') }}
                    </flux:command.item>
                    @if ($showUpgrade)
                        <flux:command.item icon="sparkles" :href="route('app.pro')" keywords="pro upgrade buy premium yearly monthly price">
                            {{ __('Upgrade to Pro') }}
                        </flux:command.item>
                    @endif
                    <flux:command.item icon="bell" :href="route('notifications.edit')" wire:navigate keywords="alerts email push digest price drop">
                        {{ __('Notification settings') }}
                    </flux:command.item>
                    <flux:command.item icon="puzzle-piece" :href="route('app.connections')" wire:navigate keywords="mcp claude chatgpt openai assistant ai agent integration connect">
                        {{ __('Connections') }}
                    </flux:command.item>
                    <flux:command.item icon="lifebuoy" :href="route('app.support')" wire:navigate keywords="help contact question bug problem feedback">
                        {{ __('Support') }}
                    </flux:command.item>
                    <flux:command.item icon="cog-6-tooth" :href="route('profile.edit')" wire:navigate keywords="profile account name email delete account remove account close account timezone time zone currency region regional">
                        {{ __('Settings') }}
                    </flux:command.item>
                    <flux:command.item icon="shield-check" :href="route('security.edit')" wire:navigate keywords="password change password two-factor 2fa authenticator passkey face id fingerprint login sign in sign out everywhere log out sessions devices hacked stolen wachtwoord">
                        {{ __('Security') }}
                    </flux:command.item>
                    <flux:command.item icon="swatch" :href="route('appearance.edit')" wire:navigate keywords="theme dark mode light mode colours colors display">
                        {{ __('Appearance') }}
                    </flux:command.item>
                    <flux:command.item icon="sparkles" :href="route('product-features.edit')" wire:navigate keywords="ai jev automatic auto categories categorise categorize sort pack same product check shop pro">
                        {{ __('Product features') }}
                    </flux:command.item>
                    <flux:command.item icon="building-storefront" :href="route('shops')" keywords="stores supermarket which shops supported unsupported winkels">
                        {{ __('Supported shops') }}
                    </flux:command.item>
                </div>

                {{-- Lazy: the search is on every page and rarely opened, so its
                     products load once it opens. Reads `results` from the
                     component: an island sees only public properties, not the
                     data from render(). --}}
                @island(name: 'results', always: true, lazy: true)
                    @placeholder
                        {{-- At the top of the dialog, so it is in view as soon as
                             that opens, however far the list below scrolls. --}}
                        <div class="absolute top-0 size-px" data-test="command-results-placeholder"></div>
                    @endplaceholder
                    @php
                        ['products' => $products, 'shops' => $shops, 'categories' => $categories] = $__livewire->results;
                    @endphp
                    @if ($shops !== [])
                        <div role="group" aria-labelledby="command-group-shops" wire:key="command-group-shops" data-command-group data-test="command-group-shops">
                            <div id="command-group-shops" class="px-2 pt-2 pb-1 text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ __('Shops') }}</div>
                            @foreach ($shops as ['host' => $host, 'name' => $name])
                                <flux:command.item
                                    :href="route('app.products.index', ['shop' => $host])"
                                    wire:navigate
                                    wire:key="command-shop-{{ $host }}"
                                    filter="manual"
                                    class="h-auto! gap-3 py-2"
                                    data-test="command-shop"
                                >
                                    <span class="flex size-10 shrink-0 items-center justify-center">
                                        <img src="{{ \App\Support\Favicon::url($host) }}" alt="" loading="lazy" class="size-5 rounded-sm" />
                                    </span>
                                    <div class="grid min-w-0 gap-0.5">
                                        <span class="truncate">{{ $name ?? $host }}</span>
                                        <span class="truncate text-sm font-normal text-zinc-600 dark:text-zinc-300">
                                            {{ $name === null ? __('Your products at this shop') : $host . ' · ' . __('Your products at this shop') }}
                                        </span>
                                    </div>
                                </flux:command.item>
                            @endforeach
                        </div>
                    @endif

                    @if ($categories !== [])
                        <div role="group" aria-labelledby="command-group-categories" wire:key="command-group-categories" data-command-group data-test="command-group-categories">
                            <div id="command-group-categories" class="px-2 pt-2 pb-1 text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ __('Categories') }}</div>
                            @foreach ($categories as ['key' => $key, 'label' => $label])
                                <flux:command.item
                                    :href="route('app.products.index', ['category' => $key])"
                                    wire:navigate
                                    wire:key="command-category-{{ $key }}"
                                    filter="manual"
                                    class="h-auto! gap-3 py-2"
                                    data-test="command-category"
                                >
                                    <span class="flex size-10 shrink-0 items-center justify-center">
                                        <flux:icon.squares-2x2 class="size-5 text-zinc-400" />
                                    </span>
                                    <div class="grid min-w-0 gap-0.5">
                                        <span class="truncate">{{ $label }}</span>
                                        <span class="truncate text-sm font-normal text-zinc-600 dark:text-zinc-300">{{ __('Your products in this category') }}</span>
                                    </div>
                                </flux:command.item>
                            @endforeach
                        </div>
                    @endif

                    @if ($products->isNotEmpty())
                        <div role="group" aria-labelledby="command-group-products" wire:key="command-group-products" data-command-group data-test="command-group-products">
                            <div id="command-group-products" class="px-2 pt-2 pb-1 text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ __('Products') }}</div>
                            @foreach ($products as ['product' => $product, 'headline' => $headline])
                                @php
                                    $shop = $headline->buyableShop();
                                @endphp
                                <flux:command.item
                                    :href="route('app.products.show', $product)"
                                    wire:navigate
                                    wire:key="command-product-{{ $product->id }}"
                                    {{-- The server already matched these; the browser's
                                         text filter would hide a shop or category match. --}}
                                    filter="manual"
                                    class="h-auto! gap-3 py-2"
                                    data-test="command-product"
                                >
                                    {{-- As the shopping list and the bell show a product. --}}
                                    <x-product-thumb :product="$product" thumbnail size="size-10" />
                                    <div class="grid min-w-0 gap-0.5">
                                        <span class="truncate">{{ $product->title }}</span>
                                        <span class="truncate text-sm font-normal text-zinc-600 dark:text-zinc-300">
                                            {{ $shop === null ? __('No shop sells this now') : $headline->text() . ' · ' . $shop->displayName() }}
                                        </span>
                                    </div>
                                </flux:command.item>
                            @endforeach
                        </div>
                    @endif
                @endisland

                {{-- Flux's list expects its empty line to exist; ours is below the list. --}}
                <ui-option-empty class="hidden"></ui-option-empty>
            </ui-options>

            {{-- A suggestion, not a result: outside the list, which may only hold
                 options, and announced when it appears. --}}
            <div aria-live="polite" class="bg-white dark:bg-zinc-700">
                <p hidden class="px-3 pb-3 pt-1 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="command-empty">
                    {{ __('Not finding what you’re looking for?') }}
                    <a href="{{ route('app.support') }}" wire:navigate class="font-medium text-brand underline-offset-4 hover:underline" data-test="command-empty-support">{{ __('Let us know') }}</a>
                </p>
            </div>
        </flux:command>
    </flux:modal>
</div>
