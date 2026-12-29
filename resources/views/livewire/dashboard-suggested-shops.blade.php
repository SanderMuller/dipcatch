<section class="min-w-0" x-data="{ hideHost: '', hideLabel: '' }" data-test="suggested-shops">
    <flux:heading size="lg" level="2" class="font-semibold! tracking-tight">{{ __('Add suggested shops to your products') }}</flux:heading>
    <flux:text size="sm" class="mt-0.5 text-zinc-500 dark:text-zinc-400">
        {{ $aiChecked
            ? __('Other shops that sell your products, most likely match first. DipCatch checks the price again once you add one.')
            : __('Other shops that sell your products, from a daily supermarket list. DipCatch checks the price again once you add one.') }}
    </flux:text>

    @if ($rows === [])
        <div class="mt-4 rounded-2xl border border-dashed border-line px-6 py-10 text-center">
            <flux:text class="text-zinc-500 dark:text-zinc-400">{{ __('No suggested shops right now.') }}</flux:text>
        </div>
        @if (\App\Services\TypeSafe\TypeSafeClient::configured())
        <x-pro-hint upsell class="mt-3" data-test="suggestions-pro-hint">
            {{ __('Pro finds more shops for you. It searches the web by name and by barcode, reads comparison sites, and checks with AI that each shop sells the same product.') }}
        </x-pro-hint>
        @endif
    @else
        {{-- How sure the match is: Jev's chance, a barcode, or with the AI
             check on, a name match Jev has not answered yet. --}}
        @php
            $match = static fn (array $row): ?array => match (true) {
                $row['barcode'] => [__('Barcode match'), 'bg-savings/10 text-savings-strong'],
                $row['chance'] !== null => [__(':percent% match', ['percent' => (int) round($row['chance'] * 100)]), $row['chance'] >= 0.85 ? 'bg-savings/10 text-savings-strong' : 'bg-amber-500/10 text-amber-700 dark:text-amber-400'],
                $aiChecked => [__('Name match'), 'bg-zinc-950/5 text-zinc-600 dark:bg-white/10 dark:text-zinc-300'],
                default => null,
            };
        @endphp

        <div class="@container mt-4">
            <ul role="list" class="grid gap-3 @xl:grid-cols-2">
                @foreach (collect($rows)->groupBy(fn (array $row): string => (string) $row['product']->id) as $productRows)
                    @php
                        $product = $productRows->first()['product'];
                        $cheapest = $product->cheapestShop;
                    @endphp
                    <li class="rounded-2xl border border-ink/10 bg-paper p-3 dark:border-white/10" wire:key="suggested-{{ $product->id }}" data-test="suggested-product">
                        <div class="flex min-w-0 items-center gap-3">
                            <x-product-thumb :product="$product" thumbnail size="size-14" />
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('app.products.show', $product) }}" wire:navigate class="line-clamp-2 font-medium underline-offset-4 hover:underline">{{ $product->title }}</a>
                                @if ($cheapest?->current_price !== null)
                                    <p class="truncate text-sm text-zinc-500 tabular-nums dark:text-zinc-400">
                                        {{ __('Now :price at :shop', ['price' => \App\Support\MoneyFormatter::format($cheapest->current_price, $cheapest->currency ?? $product->currency), 'shop' => $cheapest->displayName()]) }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        <ul role="list" class="mt-3 divide-y divide-ink/5 border-t border-ink/5 dark:divide-white/5 dark:border-white/5">
                            @foreach ($productRows as $row)
                                @php
                                    $badge = $match($row);
                                @endphp
                                <li class="pt-2.5 not-last:pb-2.5" wire:key="suggested-{{ $product->id }}-{{ $row['host'] }}" data-test="suggested-shop">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ \App\Support\Favicon::url($row['host']) }}" alt="" loading="lazy" class="size-5 shrink-0 rounded" />
                                        <p class="min-w-0 flex-1 truncate text-sm font-medium" title="{{ $row['name'] }}">{{ $row['shop'] }}</p>
                                        @php
                                            $compareModal = 'compare-' . $product->id . '-' . \Illuminate\Support\Str::slug($row['host']);
                                        @endphp
                                        <flux:modal.trigger :name="$compareModal">
                                            <flux:button
                                                size="sm"
                                                variant="ghost"
                                                square
                                                icon="arrows-right-left"
                                                :aria-label="__('Compare :shop with :product', ['shop' => $row['shop'], 'product' => $product->title])"
                                                :tooltip="__('Compare side by side')"
                                                data-test="suggested-shop-compare"
                                                class="before:absolute before:top-1/2 before:left-1/2 before:size-[max(100%,3rem)] before:-translate-1/2 pointer-fine:before:hidden"
                                            />
                                        </flux:modal.trigger>
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            square
                                            icon="arrow-top-right-on-square"
                                            :href="\App\Support\AffiliateLink::for($row['url'])"
                                            target="_blank"
                                            :rel="\App\Support\AffiliateLink::rel($row['url'])"
                                            :aria-label="__('Open :shop in a new tab to check the product', ['shop' => $row['shop']])"
                                            :tooltip="__('Open the shop page')"
                                            data-test="suggested-shop-open"
                                            class="before:absolute before:top-1/2 before:left-1/2 before:size-[max(100%,3rem)] before:-translate-1/2 pointer-fine:before:hidden"
                                        />
                                        {{-- Opens the review dialog here, on the dashboard: it reads the
                                             shop's page next to the product, then moves on to the next
                                             suggestion. The dialog opens before the server answers. --}}
                                        <flux:button
                                            size="sm"
                                            square
                                            icon="plus"
                                            x-on:click="$flux.modal({{ \Illuminate\Support\Js::from(\App\Livewire\Suggestions\ReviewSuggestedShops::MODAL) }}).show(); $wire.$dispatchTo('suggestions.review-suggested-shops', 'review-suggested-shop', { productId: {{ \Illuminate\Support\Js::from((string) $product->id) }}, host: {{ \Illuminate\Support\Js::from($row['host']) }} })"
                                            :aria-label="__('Review :shop for :product', ['shop' => $row['shop'], 'product' => $product->title])"
                                            :tooltip="__('Review and add this shop')"
                                            data-test="suggested-shop-add"
                                            class="before:absolute before:top-1/2 before:left-1/2 before:size-[max(100%,3rem)] before:-translate-1/2 pointer-fine:before:hidden"
                                        />
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button size="sm" variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Options for :shop', ['shop' => $row['shop']])" data-test="suggested-shop-more" class="before:absolute before:top-1/2 before:left-1/2 before:size-[max(100%,3rem)] before:-translate-1/2 pointer-fine:before:hidden" />
                                            <flux:menu>
                                                <flux:menu.item icon="eye-slash" x-on:click="hideHost = {{ \Illuminate\Support\Js::from($row['host']) }}; hideLabel = {{ \Illuminate\Support\Js::from($row['shop']) }}; $flux.modal({{ \Illuminate\Support\Js::from('hide-shop-' . $this->getId()) }}).show()" data-test="suggested-shop-hide">
                                                    {{ __('Don’t suggest :shop', ['shop' => $row['shop']]) }}
                                                </flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    </div>

                                    {{-- Under the shop name, so the four buttons keep the first
                                         row to themselves; pl-7 lines it up with the name. --}}
                                    @php
                                        $priceSource = match (true) {
                                            $row['checkedOn'] !== null => __('Price when checked on :date', ['date' => $row['checkedOn']->isoFormat('D MMM')]),
                                            $row['host'] === 'bol.com' => __('bol.com’s price at the last check'),
                                            default => __('Regular price from the daily dataset'),
                                        };
                                    @endphp
                                    <div class="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 pl-7">
                                        <p class="min-w-0 truncate text-sm text-zinc-500 tabular-nums dark:text-zinc-400" title="{{ $priceSource }}">
                                            {{ implode(' · ', array_filter([$row['unitPrice'], $row['packPrice']])) }}<span class="sr-only">. {{ $priceSource }}</span>
                                        </p>
                                        @if ($badge !== null)
                                            <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium {{ $badge[1] }}">{{ $badge[0] }}</span>
                                        @endif
                                    </div>
                                    @if ($row['otherSize'] !== null || $row['viaKlarna'])
                                        <p class="truncate pl-7 text-xs text-zinc-500 dark:text-zinc-400" data-test="suggested-shop-lead">
                                            {{ implode(' · ', array_filter([$row['otherSize'], $row['viaKlarna'] ? __('Found through Klarna') : null])) }}
                                        </p>
                                    @endif

                                    {{-- A dialog: a dashboard card is too narrow for two columns. No <li>
                                         inside: suggestedShopRows() in the tests reads a row up to its </li>. --}}
                                    <flux:modal :name="$compareModal" class="w-full md:max-w-2xl">
                                        <flux:heading size="lg" level="2">{{ __('Is this the same product?') }}</flux:heading>
                                        <div class="mt-4 grid gap-3 sm:grid-cols-2" data-test="suggested-shop-comparison">
                                            <div class="rounded-xl bg-white p-3 ring-1 ring-ink/10 dark:bg-white/5 dark:ring-white/10">
                                                <p class="flex items-center gap-1.5 text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">
                                                    <img src="{{ \App\Support\Favicon::url($row['host']) }}" alt="" loading="lazy" class="size-4 rounded-sm" />
                                                    {{ $row['shop'] }}
                                                </p>
                                                <p class="mt-2 text-sm font-medium"><x-title-diff :title="$row['name']" :other="$product->title" /></p>
                                                <p class="mt-1 text-sm text-zinc-500 tabular-nums dark:text-zinc-400">{{ implode(' · ', array_filter([$row['unitPrice'], $row['packPrice']])) }}</p>
                                                @if ($badge !== null)
                                                    <span class="mt-2 inline-block rounded-full px-2 py-0.5 text-xs font-medium {{ $badge[1] }}">{{ $badge[0] }}</span>
                                                @endif
                                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                                    <flux:button size="sm" icon:trailing="arrow-top-right-on-square" :href="\App\Support\AffiliateLink::for($row['url'])" target="_blank" :rel="\App\Support\AffiliateLink::rel($row['url'])">{{ __('Open the page') }}</flux:button>
                                                    <flux:button size="sm" variant="primary" icon="plus" x-on:click="$flux.modal({{ \Illuminate\Support\Js::from($compareModal) }}).close(); $flux.modal({{ \Illuminate\Support\Js::from(\App\Livewire\Suggestions\ReviewSuggestedShops::MODAL) }}).show(); $wire.$dispatchTo('suggestions.review-suggested-shops', 'review-suggested-shop', { productId: {{ \Illuminate\Support\Js::from((string) $product->id) }}, host: {{ \Illuminate\Support\Js::from($row['host']) }} })">{{ __('Review and add') }}</flux:button>
                                                </div>
                                            </div>
                                            <div class="rounded-xl bg-zinc-50 p-3 ring-1 ring-ink/10 dark:bg-white/5 dark:ring-white/10">
                                                <p class="text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">{{ __('Your product') }}</p>
                                                <div class="mt-2 flex items-start gap-3">
                                                    <x-product-thumb :product="$product" thumbnail size="size-16" />
                                                    <div class="min-w-0">
                                                        <p class="text-sm font-medium"><x-title-diff :title="$product->title" :other="$row['name']" /></p>
                                                        @foreach ($product->shops as $trackedShop)
                                                            @php
                                                                $trackedPack = $trackedShop->packSize();
                                                            @endphp
                                                            <p class="truncate text-sm text-zinc-500 dark:text-zinc-400">{{ $trackedPack === null ? $trackedShop->displayName() : $trackedShop->displayName() . ' · ' . \App\Support\UnitWord::pack($trackedPack) }}</p>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </flux:modal>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        </div>

        <x-hide-shop-confirm :name="'hide-shop-' . $this->getId()" />

        <livewire:suggestions.review-suggested-shops wire:key="review-suggested-shops" />
    @endif

    @if ($offersWebSearch)
        <livewire:ai-feature-prompt place="dashboard_suggestions" below wire:key="ai-prompt-dashboard-suggestions" />
    @endif
</section>
