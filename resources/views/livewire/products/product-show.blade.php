@php
    // Resolved once: every shop row asks the same resolver, so two rows on one
    // page can never disagree about which shops are comparable.
    $packs = $product->comparablePacks();
@endphp

<div>
    {{-- The name shortens with an ellipsis rather than wrapping the trail and pushing Edit below. --}}
    <div class="mb-4 flex items-center justify-between gap-3">
        <flux:breadcrumbs class="min-w-0">
            <flux:breadcrumbs.item :href="route('app.products.index')" wire:navigate>{{ __('Products') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item class="min-w-0 [&>div]:min-w-0"><span class="block truncate">{{ Str::limit($product->title, 40) }}</span></flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <div class="flex shrink-0 items-center gap-2">
            {{-- One element whichever way it reads, so focus stays on it after a
                 click. It names the next action rather than the state. --}}
            <flux:button
                size="sm"
                variant="ghost"
                class="rounded-full!"
                :icon="$product->isOnShoppingList() ? 'check' : 'list-bullet'"
                wire:click="toggleShoppingList"
                wire:key="shopping-list-toggle"
                data-test="shopping-list-toggle"
            >
                {{ $product->isOnShoppingList() ? __('Remove from shopping list') : __('Add to shopping list') }}
            </flux:button>

            <flux:button size="sm" variant="primary" class="rounded-full!" icon="pencil-square" :href="route('app.products.edit', $product)" wire:navigate>
                {{ __('Edit') }}
            </flux:button>
        </div>
    </div>

    @php
        $headline = \App\Support\HeadlinePrice::of($product, $packs);
        $headlineShop = $headline->shop;
        $regularUnit = $headline->isPerUnit() ? $headline->regularUnitPrice() : null;
        $belowRegular = $headline->belowRegularPercent();
    @endphp
    {{-- A drop the price has climbed back out of reads as −0%: shown as none, as on the product cards. --}}
    @php
        $dropPercent = $product->activeDropPercent();
        $activeDrop = $dropPercent > 0 ? $product->activeDrop() : null;
    @endphp
    <flux:card class="@container sm:p-6!">
        <div class="flex flex-col gap-5 @2xl:flex-row @2xl:items-start @2xl:gap-14">
            {{-- The pills render twice, and a container query shows one set: here
                 beside the photo on a narrow card, in the title row on a wide one. --}}
            <div class="flex items-start justify-between gap-4">
                <x-product-thumb :product="$product" size="size-32 @md:size-40 @2xl:size-52" />
                <x-product-status-pills :product="$product" :share-url="$shareUrl" class="flex-col items-end @2xl:hidden" />
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <flux:heading size="xl" level="1" class="text-2xl! font-semibold! tracking-tight sm:text-3xl!">{{ $product->title }}</flux:heading>
                        {{-- A wrapping row with gaps rather than "·" separators: on a
                             narrow screen a separator is left dangling at a line end.
                             A div, not flux:text: a badge is a div, and a div inside
                             a <p> closes the paragraph before it. --}}
                        <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-base text-zinc-500 sm:text-sm dark:text-zinc-400" data-test="product-meta">
                            <span>{{ trans_choice(':count shop|:count shops', $shops->count(), ['count' => $shops->count()]) }}</span>
                            {{-- Always present, so the result of a pending category is announced. --}}
                            <span aria-live="polite" aria-atomic="true">
                                @if ($product->category !== null)
                                    <a href="{{ route('app.products.index', ['category' => $product->category->value]) }}" wire:navigate data-test="product-category-badge">
                                        <flux:badge size="sm" color="zinc">{{ $product->category->label() }}</flux:badge>
                                    </a>
                                @elseif ($categorising)
                                    {{-- Sorted after the response, in a few seconds: poll
                                         until the category or its absence is known. --}}
                                    <span wire:poll.2s data-test="product-category-pending">
                                        <flux:badge size="sm" color="zinc" icon="arrow-path">{{ __('Finding a category…') }}</flux:badge>
                                    </span>
                                @else
                                    <a href="{{ route('app.products.index', ['category' => \App\Livewire\Products\ProductList::NO_CATEGORY]) }}" wire:navigate data-test="product-category-none">
                                        <flux:badge size="sm" color="zinc" icon="question-mark-circle">{{ __('No category') }}</flux:badge>
                                    </a>
                                @endif
                            </span>
                        </div>

                        @if ($product->category === null && ! $categorising && $product->suggested_category !== null)
                            <x-category-suggestion class="mt-3" :label="$product->suggested_category->label()" accept="acceptSuggestedCategory" decline="declineSuggestedCategory" data-test="product-category-suggestion" />
                        @endif
                    </div>

                    <x-product-status-pills :product="$product" :share-url="$shareUrl" class="flex-wrap items-center justify-end @max-2xl:hidden" />
                </div>

                <dl class="mt-5 grid gap-4 rounded-2xl p-4 ring-1 ring-line @md:p-5 @xl:grid-cols-[1fr_auto] @xl:items-center">
                    <div data-test="headline-price">
                        <dt class="text-base text-zinc-500 sm:text-sm dark:text-zinc-400">{{ $headline->isPerUnit() ? __('Best value') : __('Best price now') }}</dt>
                        <dd class="mt-1 text-3xl font-semibold tracking-tight tabular-nums @md:text-4xl">
                            @if ($headline->isPerUnit())
                                <span class="inline-flex flex-wrap items-baseline gap-x-3">
                                    <span>{{ $headline->text() }}</span>
                                    @if ($regularUnit)
                                        <del title="{{ __('Regular price') }}" class="text-lg font-normal text-zinc-400 decoration-1 dark:text-zinc-500">{{ \App\Support\MoneyFormatter::unitPrice($regularUnit, $headline->currency()) }} {{ \App\Support\UnitWord::labelFor($headline->unit) }}</del>
                                    @endif
                                </span>
                            @else
                                <x-shop-price :shop="$headlineShop" :fallback="$product->cheapest_price" :currency="$product->currency" />
                            @endif
                        </dd>
                        @if ($headlineShop)
                            <dd class="mt-1 flex flex-wrap items-center gap-x-2 text-base text-zinc-500 sm:text-sm dark:text-zinc-400">
                                @if ($headline->isPerUnit())
                                    <x-pack-line :line="$headline->packLine()" :bundle="false" />
                                    <span aria-hidden="true">·</span>
                                @elseif ($unitLine = $headline->unitLine())
                                    <span class="tabular-nums" data-test="headline-unit-line">{{ $unitLine }}</span>
                                    <span aria-hidden="true">·</span>
                                @endif
                                <x-shop-link :shop="$headlineShop" />
                            </dd>
                            <dd><x-shop-deal :shop="$headlineShop" :show-source="false" :before-discount="$discountChecks[$headlineShop->id] ?? null" :packs="$packs" class="mt-3" /></dd>
                        @endif

                        {{-- A note, not a warning: the headline already names the
                             better buy, so the lowest pack price is context. --}}
                        @if ($headline->lowestShop)
                            @php
                                $unitGap = $headline->lowestCostsMorePercent();
                            @endphp
                            <dd class="mt-3 text-base text-zinc-500 sm:text-sm dark:text-zinc-400" data-test="lowest-price-note">
                                {{ __('Lowest price: :line at', ['line' => $headline->packLine($headline->lowestShop)?->text()]) }}
                                {{-- Written inline rather than as x-shop-link, whose trailing
                                     newline would put a space before the period. --}}
                                <a href="{{ \App\Support\AffiliateLink::for($headline->lowestShop->url) }}" target="_blank" rel="{{ \App\Support\AffiliateLink::rel($headline->lowestShop->url) }}" class="inline-flex items-center align-bottom hover:underline underline-offset-4"><x-shop-name :host="$headline->lowestShop->host" /></a>.
                                @if ($unitGap !== null)
                                    {{ __('That is :percent% more :unit than the best value.', [
                                        'percent' => $unitGap,
                                        'unit' => $headline->comparisonWord(),
                                    ]) }}
                                @endif
                            </dd>
                        @endif
                    </div>

                    {{-- The drop an alert fired on first, as the product cards show it;
                         failing that, what a running bundle saves on the single price. --}}
                    @if ($activeDrop !== null)
                        <div class="flex flex-row-reverse items-baseline justify-end gap-3 rounded-xl bg-savings/10 px-4 py-3 text-savings-strong @xl:flex-col-reverse @xl:items-stretch @xl:gap-0 @xl:px-5 @xl:py-4" data-test="active-drop">
                            <dt class="text-base sm:text-sm @xl:mt-1">{{ $activeDrop->wasLabel() }}</dt>
                            <dd class="flex items-center gap-1 text-2xl font-semibold tracking-tight tabular-nums @xl:text-3xl">
                                <flux:icon.arrow-down class="size-6 shrink-0" />
                                {{ $dropPercent }}%
                            </dd>
                        </div>
                    @elseif ($belowRegular !== null)
                        <div class="flex flex-row-reverse items-baseline justify-end gap-3 rounded-xl bg-savings/10 px-4 py-3 text-savings-strong @xl:flex-col-reverse @xl:items-stretch @xl:gap-0 @xl:px-5 @xl:py-4" data-test="below-regular">
                            <dt class="text-base sm:text-sm @xl:mt-1">{{ __('below the regular price') }}</dt>
                            <dd class="flex items-center gap-1 text-2xl font-semibold tracking-tight tabular-nums @xl:text-3xl">
                                <flux:icon.arrow-down class="size-6 shrink-0" />
                                {{ $belowRegular }}%
                            </dd>
                        </div>
                    @else
                        <div class="flex flex-row-reverse items-baseline justify-end gap-3 rounded-xl bg-ink/5 px-4 py-3 text-zinc-500 @xl:flex-col-reverse @xl:items-stretch @xl:gap-0 @xl:px-5 @xl:py-4 dark:text-zinc-400" data-test="no-drop">
                            <dt class="text-base sm:text-sm @xl:mt-1">{{ __('No drop right now') }}</dt>
                            <dd class="text-2xl font-semibold tracking-tight @xl:text-3xl" aria-hidden="true">&ndash;</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </div>
    </flux:card>

    <flux:modal name="sharing" class="w-full max-w-lg">
        <div class="space-y-6 text-start">
            <div>
                <flux:heading size="lg">{{ __('Public sharing') }}</flux:heading>
                <flux:text class="mt-1 text-zinc-500">
                    {{ __('Anyone with the link sees the product, its prices and the shops. Your notes, the add-shop form and everything about your account stay private.') }}
                </flux:text>
            </div>

            @if ($shareMessage)
                <flux:callout icon="information-circle">{{ $shareMessage }}</flux:callout>
            @endif

            @if ($shareUrl)
                <flux:input
                    :label="__('Public link')"
                    name="share-url"
                    value="{{ $shareUrl }}"
                    readonly
                    copyable
                    class="font-mono"
                    autocomplete="off"
                    data-1p-ignore
                />

                <div class="flex flex-wrap gap-2 border-t border-zinc-950/5 pt-4 dark:border-white/10">
                    <flux:button
                        size="sm"
                        wire:click="rotateShareLink"
                        wire:confirm="{{ __('Replace the link? The current one stops working immediately.') }}"
                    >
                        {{ __('Replace link') }}
                    </flux:button>

                    <flux:button
                        size="sm"
                        variant="danger"
                        wire:click="stopSharing"
                        wire:confirm="{{ __('Stop sharing? The link stops working for everyone.') }}"
                    >
                        {{ __('Stop sharing') }}
                    </flux:button>
                </div>

                <flux:text size="sm" class="text-zinc-500">
                    {{ __('A preview someone already has can stay visible for a while after you stop sharing.') }}
                </flux:text>
            @elseif ($canShare)
                <flux:text>{{ __('This product has no public link yet.') }}</flux:text>

                <flux:button size="sm" variant="primary" class="rounded-full!" wire:click="generateShareLink">
                    {{ __('Create a public link') }}
                </flux:button>
            @else
                <x-pro-hint data-test="sharing-pro-hint">{{ __('Share a product page with its prices and shops, for a friend or a group chat. Public links are part of Pro.') }}</x-pro-hint>
            @endif
        </div>
    </flux:modal>

    {{-- Always in the DOM: a live region inserted with its text is not announced. --}}
    <div role="status" aria-live="polite">
        @if ($shopMessage)
            <flux:callout class="mt-6" icon="information-circle">{{ $shopMessage }}</flux:callout>
        @endif
    </div>

    <div class="mt-6 grid gap-6 min-[112.5rem]:grid-cols-[3fr_2fr] min-[112.5rem]:items-start">
        <section class="min-w-0 space-y-6">
            <flux:card class="@container">
                {{-- Not "Also sold at": that phrase belongs to the suggestions panel
                     below, and a test asserts it is absent when nothing matches. --}}
                {{-- The heading rides inside the partial so it shares a row with
                     the add-shop button, rather than sitting on a line of its own
                     above it. The partial also states the count and the upgrade
                     path rather than merely disabling a button. --}}
                @php
                    $comparesPer = \App\Support\UnitWord::forComparison($packs);
                @endphp
                @include('filament.partials.add-shop-header', [
                    'product' => $product,
                    'shopLimit' => $shopLimit,
                    'canAddShop' => $canAddShop,
                    'openAddShop' => $openAddShop,
                    'suggestUrl' => $suggestUrl,
                    'suggestFindingId' => $suggestFinding === null ? null : (int) $suggestFinding,
                    'heading' => __('Shop comparison'),
                    'subheading' => $packs->hasComparisonUnit()
                        ? __('Same product, different pack sizes. Sorted by price :unit.', ['unit' => $comparesPer])
                        : __('Sorted by price.'),
                ])

                <flux:table class="mt-4">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Shop') }}</flux:table.column>
                        <flux:table.column class="hidden @2xl:table-cell">{{ __('Pack size') }}</flux:table.column>
                        <flux:table.column>{{ $packs->hasComparisonUnit() ? __('Price :unit', ['unit' => $comparesPer]) : __('Price') }}</flux:table.column>
                        <flux:table.column class="hidden @4xl:table-cell">{{ __('In stock') }}</flux:table.column>
                        <flux:table.column class="hidden @4xl:table-cell">{{ __('Price read') }}</flux:table.column>
                        {{-- Named for screen readers only on a narrow table: the word
                             is wider than the menu button under it. --}}
                        <flux:table.column align="end"><span class="sr-only @2xl:not-sr-only">{{ __('Actions') }}</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($shops as $shop)
                            <flux:table.row :key="'shop-'.$shop->id">
                                <flux:table.cell class="max-w-56 align-top">
                                    <x-shop-link :shop="$shop" />
                                    @if ($shop->notes)
                                        <flux:tooltip content="{{ $shop->notes }}">
                                            <flux:icon.pencil-square data-slot="notes_indicator" class="ms-1 inline size-3 text-zinc-400" />
                                        </flux:tooltip>
                                    @endif
                                </flux:table.cell>
                                {{-- The size the comparison uses: the shop's own, or the one
                                     it borrowed from its siblings, which the unit price beside
                                     it marks as estimated. --}}
                                @php
                                    $packLine = \App\Support\PackLine::of($shop, $packs);
                                @endphp
                                <flux:table.cell class="hidden align-top tabular-nums @2xl:table-cell" data-test="shop-pack-size">
                                    @if ($packLine->sizeText !== null)
                                        {{ $packLine->sizeText }}
                                    @else
                                        <span aria-hidden="true" class="text-zinc-400">&ndash;</span>
                                        <span class="sr-only">{{ __('Unknown') }}</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="align-top tabular-nums" data-test="shop-price-cell">
                                    {{-- Per unit first: the figure the shops are compared on. The
                                         pack price beneath it is what the shop charges. --}}
                                    @if ($packs->hasComparisonUnit() && ! $shop->isReference())
                                        @php
                                            $packPriceHint = $packLine->size === null || $packLine->estimated
                                                ? __('Pack price: what :shop charges for one pack.', ['shop' => $shop->displayName()])
                                                : __('Pack price: what :shop charges for :size.', ['shop' => $shop->displayName(), 'size' => \App\Support\UnitWord::pack($packLine->size)]);
                                        @endphp
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-medium text-zinc-900 sm:text-sm dark:text-zinc-100">
                                            <x-shop-unit-price :shop="$shop" :packs="$packs" :hint="$packs->leadsWithItems()
                                                ? __('Price per item: the pack price divided by the number of items, so a set and a single one compare fairly.')
                                                : __('Price :unit: the pack price divided by the pack size, so packs of different sizes compare fairly.', ['unit' => $comparesPer])" />
                                            {{-- A stated size that cannot be read is unknown too, but an owner's size never counts there. --}}
                                            @if ($packs->for($shop)?->exclusion === \App\Enums\PackExclusion::SizeUnknown && $shop->packSize() === null && $shop->notAConsumerPriceReason() === null)
                                                <button type="button" wire:click="askPackSize('{{ $shop->id }}')" class="text-base font-medium text-zinc-900 underline underline-offset-4 sm:text-sm dark:text-white" data-test="ask-pack-size">{{ __('Add the size') }}<span class="sr-only"> {{ __('for :shop', ['shop' => $shop->displayName()]) }}</span></button>
                                            @endif
                                            {{-- The per-unit winner, marked in the row whichever price the
                                                 headline leads with: the table is sorted per unit. --}}
                                            @if ($headline->bestValue?->id === $shop->id && $shops->count() > 1)
                                                <span class="rounded-full bg-savings/10 px-2 py-0.5 text-xs font-medium text-savings-strong" data-test="best-value-chip">{{ __('Best value') }}</span>
                                            @endif
                                        </div>
                                        {{-- The size rides along until the table is wide enough
                                             for a column of its own. --}}
                                        {{-- Divs, not paragraphs: the tooltip renders a <div>, and a
                                             <div> inside a <p> closes the paragraph and strands it. --}}
                                        <div class="mt-0.5 text-base text-zinc-500 sm:text-sm @2xl:hidden dark:text-zinc-400">
                                            <flux:tooltip :content="$packPriceHint">
                                                <span tabindex="0" class="cursor-help rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"><x-pack-line :line="$packLine" :bundle="false" :marker="false" /></span>
                                            </flux:tooltip>
                                        </div>
                                        <div class="mt-0.5 hidden text-base text-zinc-500 sm:text-sm @2xl:block dark:text-zinc-400">
                                            <flux:tooltip :content="$packPriceHint">
                                                <span tabindex="0" class="cursor-help rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" data-test="pack-price-hint">{{ \App\Support\MoneyFormatter::format($packLine->price, $shop->currency) }}@if ($packLine->aside !== null) · {{ $packLine->aside }}@endif</span>
                                            </flux:tooltip>
                                        </div>
                                    @else
                                        <p class="text-base font-medium text-zinc-900 sm:text-sm dark:text-zinc-100">
                                            <x-shop-price :shop="$shop" />
                                        </p>
                                        @if ($shop->isReference() || $shop->notAConsumerPriceReason() !== null)
                                            {{-- A link's note, or a price nobody here pays. --}}
                                            <p class="mt-0.5 text-base text-zinc-500 sm:text-sm dark:text-zinc-400">
                                                <x-shop-unit-price :shop="$shop" :packs="$packs" />
                                            </p>
                                        @elseif ($shop->packSize() === null && $shop->ownerPackSize() === null)
                                            {{-- No live shop has a size, so nothing compares per unit yet. --}}
                                            <p class="mt-0.5 text-base text-zinc-500 sm:text-sm dark:text-zinc-400">
                                                {{ __('Pack size unknown') }}
                                                <button type="button" wire:click="askPackSize('{{ $shop->id }}')" class="ms-1 font-medium text-zinc-900 underline underline-offset-4 dark:text-white" data-test="ask-pack-size">{{ __('Add the size') }}<span class="sr-only"> {{ __('for :shop', ['shop' => $shop->displayName()]) }}</span></button>
                                            </p>
                                        @endif
                                    @endif
                                    <x-price-verdict :verdict="$verdicts[$shop->id] ?? null" class="mt-1.5" />
                                    {{-- A price that is only good until a date says so, or the
                                         number reads as permanent when it is not. --}}
                                    <x-shop-deal :shop="$shop" :before-discount="$discountChecks[$shop->id] ?? null" :packs="$packs" class="mt-2 max-w-xl" />
                                    {{-- An offer only some shoppers can claim is named, so the
                                         headline price is not read as everyone's price. --}}
                                    @php
                                        $conditional = $shop->conditionalOffer();
                                    @endphp
                                    @if ($conditional)
                                        <flux:text size="sm" class="text-zinc-500">
                                            {{ $conditional->label }} · {{ \App\Support\MoneyFormatter::format($conditional->price, $shop->currency) }}
                                        </flux:text>
                                    @endif
                                    @php
                                        $stock = match ($shop->current_in_stock) {
                                            true => ['label' => __('In stock'), 'icon' => 'check-circle', 'class' => 'text-savings-strong'],
                                            false => ['label' => __('Out of stock'), 'icon' => 'x-circle', 'class' => 'text-amber-600 dark:text-amber-500'],
                                            default => ['label' => __('Stock unknown'), 'icon' => 'question-mark-circle', 'class' => 'text-zinc-400'],
                                        };
                                    @endphp
                                    {{-- Stock is plain text with an icon, not a badge: the badges
                                         above say how good the price is. --}}
                                    <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-base text-zinc-500 sm:text-sm @4xl:hidden dark:text-zinc-400">
                                        <span class="inline-flex items-center gap-1" data-test="shop-stock">
                                            <flux:icon :icon="$stock['icon']" variant="micro" :class="'size-4 shrink-0 ' . $stock['class']" />
                                            {{ $stock['label'] }}
                                        </span>
                                        <span aria-hidden="true">·</span>
                                        <x-shop-freshness :shop="$shop" />
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="hidden align-top @4xl:table-cell" data-test="shop-stock-cell">
                                    <flux:tooltip :content="$stock['label']">
                                        <span class="inline-flex">
                                            <flux:icon :icon="$stock['icon']" variant="micro" :class="'size-4 shrink-0 ' . $stock['class']" />
                                            <span class="sr-only">{{ $stock['label'] }}</span>
                                        </span>
                                    </flux:tooltip>
                                </flux:table.cell>
                                <flux:table.cell class="hidden align-top @4xl:table-cell">
                                    <x-shop-freshness :shop="$shop" />
                                </flux:table.cell>
                                <flux:table.cell align="end" class="align-top">
                                    <flux:dropdown>
                                        <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" />
                                        <flux:menu>
                                            <flux:menu.item icon="arrow-top-right-on-square" :href="\App\Support\AffiliateLink::for($shop->url)" target="_blank" :rel="\App\Support\AffiliateLink::rel($shop->url)">
                                                {{ __('Open') }}
                                            </flux:menu.item>
                                            @if (filled($shop->host))
                                                <flux:menu.item icon="building-storefront" :href="route('app.products.index', ['shop' => $shop->host])" wire:navigate data-test="shop-products">
                                                    {{ __('Your products at this shop') }}
                                                </flux:menu.item>
                                            @endif
                                            <flux:menu.item icon="pencil-square" wire:click="editShop('{{ $shop->id }}')">
                                                {{ __('Edit shop') }}
                                            </flux:menu.item>
                                            <flux:menu.item
                                                icon="exclamation-triangle"
                                                :href="route('app.support', ['type' => \App\Enums\SupportRequestType::ShopIssue->value, 'shop_url' => $shop->url])"
                                                wire:navigate
                                            >
                                                {{ __('Report a problem') }}
                                            </flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item icon="trash" variant="danger" wire:click="removeShop('{{ $shop->id }}')" wire:confirm="{{ __('Remove this shop?') }}">
                                                {{ __('Remove') }}
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="6" class="py-10 text-center">
                                    <flux:text class="text-zinc-500">{{ __('No shops yet. Add one to start following a price.') }}</flux:text>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>

                @if ($packs->hasComparisonUnit() && $shops->contains(fn ($shop): bool => ! $shop->isReference() && $packs->for($shop)?->isSizeInDoubt() === true))
                    <livewire:ai-feature-prompt place="pack_size" below :key="'ai-prompt-pack-size-' . $product->id" />
                @endif

                @if ($editingShopId)
                    @php
                        $editing = $shops->firstWhere('id', $editingShopId);
                    @endphp
                    @if ($editing)
                        <flux:card class="mt-6">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <flux:heading size="lg">{{ $editing->displayName() }}</flux:heading>
                                    <flux:text class="mt-1 text-zinc-500">
                                        {{ __('Fix the link when the shop moves the product, say how much is in the pack when the page does not, and keep your own notes about buying there.') }}
                                    </flux:text>
                                </div>

                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('editingShopId', null)" :aria-label="__('Close')" />
                            </div>

                            <div class="mt-4 space-y-4">
                                {{-- Saving the URL re-checks the price on the spot, so it is
                                     its own button rather than part of one save. --}}
                                <div class="space-y-2">
                                    <flux:input wire:model="editingUrl" :label="__('Product link')" type="url" />
                                    <flux:button size="sm" wire:click="saveEditedUrl">{{ __('Save the link and check again') }}</flux:button>
                                </div>

                                @if (! $editing->isReference() && $editing->packSize() === null)
                                    <div class="space-y-2" data-test="edit-pack-size">
                                        <flux:input.group
                                            :label="__('How much is in this pack?')"
                                            :description="__('Enter the number and pick the unit. It counts for this shop only, until the shop states a size itself. Leave it empty to remove your size.')"
                                            error:name="editingPackAmount"
                                            class="max-w-64"
                                        >
                                            <flux:input
                                                wire:model="editingPackAmount"
                                                wire:keydown.enter="saveEditedPackSize"
                                                x-on:ask-pack-size.window="$nextTick(() => { $el.scrollIntoView({ block: 'center' }); $el.focus() })"
                                                inputmode="decimal"
                                                placeholder="660"
                                                autocomplete="off"
                                                data-test="edit-pack-size-amount"
                                            />
                                            <flux:select wire:model="editingPackUnit" :aria-label="__('Unit')" class="max-w-fit" data-test="edit-pack-size-unit">
                                                @foreach (\App\Support\OwnerPackSizeField::UNITS as $value => $label)
                                                    <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
                                                @endforeach
                                            </flux:select>
                                        </flux:input.group>
                                        <flux:button size="sm" wire:click="saveEditedPackSize" data-test="edit-pack-size-save">{{ __('Save size') }}</flux:button>
                                    </div>
                                @endif

                                <div class="space-y-2">
                                    <flux:textarea
                                        wire:model="editingNotes"
                                        :label="__('Notes')"
                                        :placeholder="__('Ships only to NL, coupon CODE10, free delivery over 30 euro…')"
                                        rows="3"
                                    />
                                    <flux:button size="sm" wire:click="saveEditedNotes">{{ __('Save notes') }}</flux:button>
                                </div>
                            </div>
                        </flux:card>
                    @endif
                @endif
            </flux:card>

            <flux:card data-test="alerts-card">
                <div class="flex items-center gap-1">
                    <flux:heading size="lg" level="2" class="font-semibold! tracking-tight">{{ __('Alerts') }}</flux:heading>
                    {{-- The threshold is the one figure on this page the user
                         sets, so it carries its own way back to the form. --}}
                    <flux:tooltip :content="__('Edit alert threshold')">
                        <flux:button
                            size="xs"
                            variant="subtle"
                            icon="pencil-square"
                            :href="route('app.products.edit', $product)"
                            wire:navigate
                            :aria-label="__('Edit alert threshold')"
                            data-test="edit-alert-threshold"
                        />
                    </flux:tooltip>
                </div>
                <flux:text size="sm" class="mt-0.5 text-zinc-500">{{ __('DipCatch tells you when a price meets one of these.') }}</flux:text>
                <p class="mt-3 text-2xl font-semibold tracking-tight tabular-nums" data-test="alert-rules">
                    {{ $alertRules[0]['value'] ?? __('Any drop') }}
                </p>
                @if ($alertRules[0]['below'] ?? false)
                    <p class="text-base text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ isset($alertRules[0]['pack']) ? __('when a price reaches it (:pack)', ['pack' => $alertRules[0]['pack']]) : __('when a price reaches it') }}
                    </p>
                @endif
                {{-- One line per rule, so every rule set on the form shows. --}}
                @foreach (array_slice($alertRules, 1) as $rule)
                    <p class="mt-1 text-base font-medium tabular-nums text-zinc-600 sm:text-sm dark:text-zinc-300">
                        {{ $rule['below'] ? __('or :value or less', ['value' => $rule['value']]) : __('or :value', ['value' => $rule['value']]) }}
                        @isset($rule['pack'])
                            <span class="font-normal text-zinc-500 dark:text-zinc-400">({{ $rule['pack'] }})</span>
                        @endisset
                    </p>
                @endforeach
                @if ($awaitsConfirmation)
                    <p class="mt-3 flex items-start gap-1.5 text-base text-zinc-500 sm:text-sm dark:text-zinc-400" data-test="confirming-drop">
                        <flux:icon.clock variant="micro" class="mt-1 size-4 shrink-0 sm:mt-0.5" />
                        <span>{{ __('Confirming a large drop. The alert follows once a second reading agrees.') }}</span>
                    </p>
                @endif
                <x-pro-hint upsell class="mt-4" data-test="recheck-pro-hint">
                    {{ __('Your plan checks each shop every :free hours. Pro checks every :pro hours, so a short deal reaches you sooner.', [
                        'free' => \App\Billing\Entitlements::of(\App\Billing\Plan::Free)->recheckIntervalHours(),
                        'pro' => \App\Billing\Entitlements::of(\App\Billing\Plan::Pro)->recheckIntervalHours(),
                    ]) }}
                </x-pro-hint>
            </flux:card>
        </section>
        <section class="min-w-0">
            @php
                $perUnit = \App\Support\UnitWord::forCode($chart['unit']);
            @endphp
            {{-- A current price with no pack size has no point on the per-unit line,
                 and a line that only began at the last check is one dot on an
                 empty chart. Both open on the pack price. --}}
            @php
                $basis = $perUnit !== null && is_float(array_last($chart['rows'])['unit'] ?? null) && $chart['unitCoverage'] >= \App\Charts\UnitLineCoverage::READABLE ? 'unit' : 'price';
            @endphp
            <flux:card x-data="{ basis: '{{ $basis }}' }" wire:key="price-history-{{ $perUnit === null ? 'pack' : 'both' }}-{{ $basis }}-{{ $range }}" data-test="price-history">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <flux:heading size="lg" level="2" class="font-semibold! tracking-tight">{{ __('Price over time') }}</flux:heading>
                        @if ($perUnit === null)
                            <flux:text size="sm" class="mt-0.5 text-zinc-500">{{ __('Price per pack, at the shop with the lowest price.') }}</flux:text>
                        @else
                            <flux:text size="sm" class="mt-0.5 text-zinc-500" x-show="basis === 'unit'" :x-cloak="$basis !== 'unit'">{{ __('Price :unit, at the shop that is the best value.', ['unit' => $perUnit]) }}</flux:text>
                            <flux:text size="sm" class="mt-0.5 text-zinc-500" x-show="basis === 'price'" :x-cloak="$basis !== 'price'">{{ __('Price per pack, at the shop with the lowest price.') }}</flux:text>
                        @endif
                    </div>

                    @php
                        $shortRanges = ['30' => __('1M'), '90' => __('3M'), '365' => __('1Y'), 'all' => __('All')];
                    @endphp
                    <flux:radio.group variant="segmented" size="sm" wire:model.live="range" :aria-label="__('Range')" data-test="price-history-range">
                        @foreach ($ranges as $value => $label)
                            <flux:radio value="{{ $value }}" :aria-label="__($label)">{{ $shortRanges[$value] ?? __($label) }}</flux:radio>
                        @endforeach
                    </flux:radio.group>
                </div>

                @if ($perUnit !== null)
                    <div class="mt-3 flex items-center justify-end gap-2">
                        <flux:radio.group variant="segmented" size="sm" x-model="basis" :aria-label="__('Show')" data-test="price-history-basis">
                            <flux:radio value="unit">{{ __('Best value') }}</flux:radio>
                            <flux:radio value="price">{{ __('Lowest price') }}</flux:radio>
                        </flux:radio.group>
                        <flux:tooltip :content="__('Lowest price follows the lowest pack price. That can be a small pack that costs more :unit than a bigger one.', ['unit' => $perUnit])">
                            <flux:button icon="information-circle" size="sm" variant="subtle" inset :aria-label="__('About lowest price')" />
                        </flux:tooltip>
                    </div>
                @endif

                @if ($historyNotice !== null)
                    <x-pro-hint class="mt-4" data-test="history-pro-hint">{{ $historyNotice }}</x-pro-hint>
                @endif

                @if ($chart['rows'] === [])
                    <flux:text class="mt-4 text-zinc-500">{{ __('No price history yet.') }}</flux:text>
                @else
                    @php
                        $currency = ['style' => 'currency', 'currency' => $chart['currency']];
                        $unitCurrency = $chart['unitDecimals'] > 2 ? [...$currency, 'maximumFractionDigits' => $chart['unitDecimals']] : $currency;
                        $packLabel = __('Lowest price');
                        $unitLabel = $perUnit === null ? null : __('Best value :unit', ['unit' => $perUnit]);
                    @endphp
                    @foreach ($perUnit === null ? ['price'] : ['unit', 'price'] as $field)
                        @php
                            $isUnit = $field === 'unit';
                            $notifiedField = $isUnit ? 'notifiedUnit' : 'notified';
                            $nowField = $isUnit ? 'nowUnit' : 'now';
                        @endphp
                        <div wire:key="price-history-{{ $field }}" x-show="basis === '{{ $field }}'" @if ($field !== $basis) x-cloak @endif>
                            <flux:chart :value="$chart['rows']" class="mt-4 h-72 sm:h-80 min-[112.5rem]:h-120" data-test="price-history-chart-{{ $field }}">
                                <flux:chart.svg :gutter="$chart['hasNotified'] ? '52 8 8 8' : '20 8 8 8'">
                                    <flux:chart.area :field="$field" class="text-chart/15 dark:text-chart/20" curve="none" />
                                    <flux:chart.line :field="$field" class="text-chart-line" stroke-width="2" curve="none" />
                                    {{-- Before the alert point, so an alert moments before now stays on top. --}}
                                    <flux:chart.point :field="$nowField" class="text-chart-line" r="5" stroke-width="3" />
                                    @if ($chart['hasNotified'])
                                        <flux:chart.point :field="$notifiedField" class="text-alert" r="5" stroke-width="3" />
                                    @endif
                                    <flux:chart.axis axis="x" field="date" :format="['month' => 'short', 'day' => 'numeric']">
                                        <flux:chart.axis.tick class="text-xs text-zinc-400" />
                                        <flux:chart.axis.line class="text-ink/10" />
                                    </flux:chart.axis>
                                    @php
                                        $yTicks = \App\Charts\ChartScale::ticks(array_values(array_filter(array_column($chart['rows'], $field), is_float(...))), $isUnit ? $chart['unitDecimals'] : 2);
                                    @endphp
                                    <flux:chart.axis axis="y" :tick-start="$yTicks[0] ?? 'min'" :tick-end="array_last($yTicks) ?? 'auto'" :tick-values="$yTicks === [] ? null : $yTicks" :format="$isUnit ? $unitCurrency : $currency">
                                        <flux:chart.axis.grid class="text-ink/5" />
                                        <flux:chart.axis.tick class="text-xs text-zinc-400" />
                                    </flux:chart.axis>
                                    <flux:chart.cursor class="text-ink/20" stroke-dasharray="4 4" />
                                </flux:chart.svg>
                                <flux:chart.tooltip>
                                    <flux:chart.tooltip.heading field="date" :format="['month' => 'short', 'day' => 'numeric', 'hour' => 'numeric', 'minute' => '2-digit']" />
                                    <flux:chart.tooltip.value :field="$isUnit ? 'unitShop' : 'shop'" :label="__('Shop')" />
                                    @if ($isUnit)
                                        <flux:chart.tooltip.value field="unit" :label="$unitLabel" :format="$unitCurrency" />
                                        <flux:chart.tooltip.value field="price" :label="$packLabel" :format="$currency" />
                                    @else
                                        <flux:chart.tooltip.value field="price" :label="$packLabel" :format="$currency" />
                                        @if ($unitLabel !== null)
                                            <flux:chart.tooltip.value field="unit" :label="$unitLabel" :format="$unitCurrency" />
                                        @endif
                                    @endif
                                    @if ($chart['hasBundles'])
                                        <flux:chart.tooltip.value field="bundle" :label="__('Deal')" />
                                    @endif
                                    @if ($chart['hasNotified'])
                                        <flux:chart.tooltip.value field="notified" :label="__('Notified')" :format="$currency" />
                                    @endif
                                </flux:chart.tooltip>
                                {{-- The last alert, labelled on the chart without a hover, as
                                     the brand kit shows it. --}}
                                @php
                                    $lastNotified = array_last(array_filter($chart['rows'], fn (array $row): bool => isset($row[$notifiedField])));
                                @endphp
                                @if ($lastNotified !== null)
                                    <x-chart-point-label :series="$notifiedField" data-test="notified-callout-{{ $field }}">
                                        <p class="text-xs font-medium text-alert">{{ __('Notified') }}</p>
                                        <p class="text-sm font-semibold whitespace-nowrap tabular-nums">
                                            {{-- The price the alert stated, on either line: the per-unit
                                                 point only marks when it fired. --}}
                                            {{ \App\Support\MoneyFormatter::format((string) $lastNotified['notified'], $chart['currency']) }}
                                        </p>
                                    </x-chart-point-label>
                                @endif
                                {{-- Where the line ends: today's value, so a jump at the right
                                     edge reads as news, not as a line cut off. Below the
                                     point, so it never meets the alert label above one. --}}
                                @php
                                    $latest = $chart['latest'][$field];
                                @endphp
                                @if ($latest !== null)
                                    <x-chart-point-label :series="$nowField" placement="below-left" data-test="now-callout-{{ $field }}">
                                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                            {{ __('Now') }}
                                            @if ($latest['dropToday'] !== null)
                                                <span class="text-savings-strong dark:text-savings"><span aria-hidden="true">· ↓</span> {{ __(':percent% lower today', ['percent' => $latest['dropToday']]) }}</span>
                                            @endif
                                        </p>
                                        <p class="text-sm font-semibold whitespace-nowrap tabular-nums">
                                            {{ $isUnit ? \App\Support\MoneyFormatter::unitPrice((string) $latest['value'], $chart['currency']) . ' ' . $perUnit : \App\Support\MoneyFormatter::format((string) $latest['value'], $chart['currency']) }}
                                        </p>
                                    </x-chart-point-label>
                                @endif
                                @if ($chart['hasNotified'])
                                    <div class="pointer-events-none absolute inset-x-0 top-3 z-10 flex flex-wrap justify-center gap-x-5 gap-y-2">
                                        <flux:chart.legend :label="$isUnit ? __('Best value') : $packLabel">
                                            <flux:chart.legend.indicator class="bg-chart-line" />
                                        </flux:chart.legend>
                                        <flux:chart.legend :label="__('Notified')">
                                            <flux:chart.legend.indicator class="bg-alert" />
                                        </flux:chart.legend>
                                    </div>
                                @endif
                            </flux:chart>
                        </div>
                    @endforeach
                @endif

                <livewire:products.price-changes :product="$product" :range="$range" wire:key="price-changes-{{ $product->id }}" />
            </flux:card>
        </section>

    </div>
</div>
