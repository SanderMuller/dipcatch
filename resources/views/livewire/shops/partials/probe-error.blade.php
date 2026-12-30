{{--
    The probe error copy for every `ProbeFailure` code. Shared by add-shop and
    add-product-wizard — `$url` and `$errorContext` are public component
    properties, so an `@include` inherits them the same way manual-selector
    and variant-chooser already do.
--}}
@switch($errorCode)
    @case('invalid_url')
        That does not look like a product link.
        @break
    @case('empty_url')
        Paste a product link above.
        @break
    @case('duplicate')
        @php $dupHost = $errorContext['existing_shop_host'] ?? null; @endphp
        This URL is already tracked for this product{{ $dupHost ? ' (' . \App\Support\ShopNames::label($dupHost) . ')' : '' }}.
        @break
    @case('robots_disallowed')
        This shop's robots.txt forbids automated access.
        @break
    @case('blocked')
        @if ($errorContext['persistent'] ?? false)
            This shop has blocked our last {{ $errorContext['failures'] ?? 0 }} requests. Trying again won't help.
        @else
            This shop is blocking automated checks (Cloudflare/Akamai). We can't track it right now.
        @endif
        @break
    @case('host_rate_limited')
        This shop returned a rate-limit response (HTTP 429). Try again in {{ $errorContext['retry_after_seconds'] ?? '~60' }} seconds.
        @break
    @case('local_throttle')
        We're spacing out checks to this shop to be polite. Try again in {{ $errorContext['retry_after_seconds'] ?? '~60' }} seconds.
        @break
    @case('probe_rate_limited')
        You have checked too many links in the last minute. Try again in {{ $errorContext['retry_after_seconds'] ?? '~60' }} seconds.
        @break
    @case('temporary_failure')
        @if ($errorContext['persistent'] ?? false)
            This shop hasn't answered our last {{ $errorContext['failures'] ?? 0 }} requests. Trying again now won't help.
        @else
            The shop is having a server problem (HTTP {{ $errorContext['status'] ?? '5xx' }}). Try again later.
        @endif
        @break
    @case('http_error')
        @if (\App\Enums\ProbeFailure::HttpError->saysGone($errorContext))
            The shop no longer has this page. It may have stopped selling the product, or moved it to another link.
        @else
            The shop answered with an error. Check the link and try again.
        @endif
        @break
    @case('currency_mismatch')
        That shop sells in {{ $errorContext['actual'] ?? '?' }} but this product is tracked in {{ $errorContext['expected'] ?? '?' }}. Multi-currency tracking is not supported yet.
        @break
    @case('extraction_failed')
        @if (($errorContext['reason'] ?? null) === 'amazon_no_featured_offer')
            Amazon has no main offer for this product right now. The page only shows "See All Buying Options", or Amazon does not ship this product to the address it assumes for DipCatch. There is no price on the page to read, so try again later.
        @else
            DipCatch could not read a price from that page. Most shops work from the product URL itself.
            <x-shop-request-link :url="$url" class="font-medium" />
        @endif
        @break
    @case('shop_not_servable')
        This shop builds its prices in the browser, so there is nothing for DipCatch to read on the page. It cannot be tracked.
        @break
    @case('not_a_shop')
        This is a comparison site, not a shop. Paste the link of the shop that sells it.
        @if (! empty($errorContext['leads']))
            <x-shops.klarna-leads :leads="$errorContext['leads']" :looking-up="($errorContext['looking_up'] ?? false) === true" />
        @endif
        @break
    @case('not_listed_online')
        {{ $errorContext['shop'] ?? 'This shop' }} does not list this product on its website, so there is no price to read. Search the shop's own site for it, or add another shop.
        @break
    @case('not_in_dataset')
        @php $njReason = $errorContext['reason'] ?? null; @endphp
        @if ($njReason === 'unrecognized_url')
            No product id found in that URL. Paste a product page URL for this shop (not a category or search page).
        @elseif ($njReason === 'dataset_empty')
            The daily price dataset has not been loaded yet. Run <code>php artisan dipcatch:refresh-checkjebon</code> once.
        @else
            This product is not in the daily price dataset (checkjebon.nl). DipCatch can only track dataset-listed products for this shop.
        @endif
        @break
    @default
        {{ $errorCode }}
@endswitch
