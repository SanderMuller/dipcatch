{{-- /llms.txt — https://llmstxt.org. Plain text, English only.

     Numbers come from config so this cannot drift from the app.

     Values are echoed with {!! !!} on purpose: the response is text/plain,
     where Blade's HTML escaping would render an apostrophe in a config value
     as &#039;. Everything interpolated here is operator-set config or a
     route, never user input. --}}
# {!! config('app.name') !!}

> {!! config('app.name') !!} is a price-alert service for the Netherlands, for the things you buy anyway: groceries, pet food, coffee, skincare, vacuum-cleaner filters, water filters, anything that runs out. You paste a product link from a supermarket or webshop, add the same product from other shops, and {!! config('app.name') !!} compares them on unit price (per kilo, litre or piece) and tells you when the cheapest one drops.

Site: {!! route('home') !!}
@if (filled($contactEmail))
Contact: {!! $contactEmail !!}
@endif
Languages: English (default), Dutch ({!! \App\Support\MarketingUrl::to('home', locale: 'nl') !!})

## What it does

- Paste a product URL from almost any webshop. Albert Heijn, Jumbo, Dirk, Lidl, Aldi, SPAR, DekaMarkt, Poiesz, Vomar, bol.com, Amazon country sites, Zooplus, Bitiba, Dierapotheker, Pets Place, Medpets, Welkoop, Pets at Home, The Ordinary, Lookfantastic, Cult Beauty and Ulta have a reader of their own when a generic read is not enough or not reliable. Shops that block bots or only load the price with JavaScript will not work; Etos, Walmart, Kruidvat, Boots, Superdrug and Notino block DipCatch today, and Target loads its price with a script.
- Reads AH Bonus and Dirk promo prices, not only the shelf price.
- Compares pack sizes fairly by working out the price per kilo, litre or piece.
- Re-checks each shop about every {!! $recheckIntervalHours !!} hours.
- Alerts by daily email digest, in the app, or browser push.
- Works from an assistant: a remote MCP server at {!! url('/mcp') !!} lets Claude, or another assistant that can connect to outside tools, add products, compare shops and set price alerts after you sign in. Works on Free and Pro.
- Gives every product an optional public page with the price per shop and a 90-day chart.

## Plans

- Free: {!! $maxProducts === null ? 'unlimited' : $maxProducts !!} products, {!! $maxShopsPerProduct === null ? 'unlimited' : $maxShopsPerProduct !!} shops per product. No card needed.
- Pro: up to {!! $proMaxProducts !!} products, as many shops per product as you like, new products sorted into categories automatically once switched on, and prices checked more often. See {!! route('pricing') !!}.

## Pages

- [Homepage]({!! route('home') !!}): what {!! config('app.name') !!} is, how it works, and the FAQ.
- [Pricing]({!! route('pricing') !!}): what Free and Pro include.
- [Price alert apps compared]({!! route('price-alert-apps') !!}): nine price alert apps for the Netherlands, ours included, by shops, type of alert and cost.
- [Privacy]({!! route('privacy') !!}): what is stored, why, and for how long.
- [Sign up]({!! route('register') !!}): create a free account.
@foreach (\App\Support\UseCases::all() as $useCase)
- [{!! $useCase->heading !!}]({!! $useCase->url() !!}): {!! $useCase->description !!}
@endforeach

## For shop operators

- The crawler identifies as DipCatchBot, reads robots.txt before every request and honours it. It fetches one product page per tracked shop about every {!! $recheckIntervalHours !!} hours. Details: {!! route('bot') !!}
