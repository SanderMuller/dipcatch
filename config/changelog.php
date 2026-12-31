<?php declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | What's new
    |--------------------------------------------------------------------------
    |
    | The entries on the in-app "What's new" page (`app.changelog`), in any
    | order: the page sorts them newest first. This is not `CHANGELOG.md`,
    | which CI rewrites on every release.
    |
    | Each entry is a shipped change a user would notice: a new feature, a
    | new shop, a Pro feature, or a fix. The `changelog` skill decides what
    | earns an entry and how it is written. English only, plain text; a
    | blank line in `body` starts a new paragraph.
    |
    | `category` is a `App\Enums\ChangelogCategory` value: feature, shop,
    | pro or fix. `date` is the day it shipped, as YYYY-MM-DD.
    |
    | Optional: `link` (a route name and a button label) points to where the
    | feature lives. `video` is the slug of `public/changelog/<slug>.mp4` and
    | its `.jpg` poster, made with the `changelog-video` skill. `image` (a
    | `src` under `public/` and an `alt`) is a screenshot. An entry has a
    | video or an image, never both.
    |
    */

    'entries' => [
        [
            'date' => '2026-12-31',
            'category' => 'fix',
            'title' => 'Poiesz and Vomar prices work again',
            'body' => "Poiesz and Vomar changed their websites, so DipCatch could no longer read their product pages. Prices of products you track at Poiesz stopped updating around 28 December. They update again, deals included.\n\nYou can also add products from both shops again.",
        ],
        [
            'date' => '2026-12-30',
            'category' => 'fix',
            'title' => 'Suggested shops without the product are removed',
            'body' => "Some suggested shops no longer sold the product, and opening one asked you for technical details. DipCatch now says that the product is gone, removes the suggestion and offers you the next one.\n\nIt also checks older suggestions again, so you should run into fewer of these.",
        ],
        [
            'date' => '2026-12-29',
            'category' => 'feature',
            'title' => 'Add DipCatch from Claude\'s directory',
            'body' => "DipCatch is now in Claude's directory, so connecting takes fewer steps. Open Connections, choose Connect Claude, and sign in.\n\nAlready connected? Then you don't have to do anything.",
            'link' => ['route' => 'app.connections', 'label' => 'Connect Claude'],
        ],
        [
            'date' => '2026-12-29',
            'category' => 'feature',
            'title' => 'The Dutch pages have Dutch addresses',
            'body' => 'The Dutch pages on our website now have addresses of their own, such as dipcatch.eu/nl/prijzen. Links you saved or shared before still work.',
            'link' => ['route' => 'nl.home', 'label' => 'Open the Dutch homepage'],
        ],
        [
            'date' => '2026-12-15',
            'category' => 'feature',
            'title' => 'DipCatch extension for Chrome',
            'body' => "With the DipCatch extension for Chrome, you can track a product from the shop's own page. Click the DipCatch button in the toolbar, and you don't have to copy the link. If you already track the product, you can add the shop to it.\n\nTurn on \"Show DipCatch on shop pages\" in the extension, and product pages get a \"Save to DipCatch\" button. A green check on it means you already track that product.",
            'image' => ['src' => 'changelog/chrome-extension.png', 'alt' => 'The DipCatch panel open next to a desk lamp on a shop page, with the name, the price and a button to track it'],
            'link' => ['route' => 'extension.chrome', 'label' => 'Get it from the Chrome Web Store'],
        ],
        [
            'date' => '2026-12-15',
            'category' => 'fix',
            'title' => 'Amazon links from suggested products work now',
            'body' => 'Some Amazon links could not be added, such as the one you get after clicking a suggested product. DipCatch now reads them like any other Amazon link.',
        ],
        [
            'date' => '2026-11-23',
            'category' => 'fix',
            'title' => 'Right prices at Viking Direct',
            'body' => "Viking Direct now shows the price of one pack, with VAT. Before, it showed the bulk price without VAT.\n\nPack sizes written like \"15 stuks à 20 g\" are read correctly now too, so the price per kilo is right.",
        ],
        [
            'date' => '2026-11-22',
            'category' => 'feature',
            'title' => 'Clearer buttons in your price alert email',
            'body' => 'Each product in your daily price alert email now has two buttons. One opens it in DipCatch, and the other takes you straight to the shop with the lowest price.',
        ],
        [
            'date' => '2026-11-21',
            'category' => 'feature',
            'title' => 'Upcoming deals show their price per unit',
            'body' => "An upcoming deal on a product page now shows what it costs per piece, kilo or litre, so you can compare it with the other shops before it starts.",
        ],
        [
            'date' => '2026-11-21',
            'category' => 'fix',
            'title' => 'Kamera Express products can be added',
            'body' => "DipCatch can now read the price on Kamera Express product pages, along with other shops that set up their pages the same way.",
        ],
        [
            'date' => '2026-11-21',
            'category' => 'fix',
            'title' => 'Check a shop link again',
            'body' => "On a product page, \"Save the link and check again\" now checks the price even when you keep the same link. Before, it did nothing.",
        ],
        [
            'date' => '2026-11-21',
            'category' => 'fix',
            'title' => 'AH bonus prices and offers with steps',
            'body' => "Albert Heijn changed how it shares product details, and DipCatch now reads them the new way, so AH bonus prices and next week's offers keep showing.\n\nOffers with steps, like \"1 stuk 50% korting, 2 stuks 60% korting\", now count too. You see the offer before it starts. Once it runs, your price uses the cheapest step.",
        ],
        [
            'date' => '2026-11-20',
            'category' => 'feature',
            'title' => 'Choose whether your visits help improve DipCatch',
            'body' => "DipCatch now counts page visits itself, without cookies or tracking scripts. When you're signed in, the pages you open show us which features people use and where they get stuck.\n\nYou can switch this off with \"Use my visits to improve DipCatch\" in Settings, under Profile.",
            'link' => ['route' => 'profile.edit', 'label' => 'Open your profile settings'],
        ],
        [
            'date' => '2026-11-20',
            'category' => 'fix',
            'title' => 'No warning for another pack size',
            'body' => "When you add a shop that sells your product in another size, DipCatch no longer warns you. It shows both sizes and compares them per kilo, litre or piece.\n\nWith Pro, the AI check now only warns when a shop sells a different product or flavour. The shops Pro finds for you can now be other sizes too.",
        ],
        [
            'date' => '2026-11-16',
            'category' => 'feature',
            'title' => 'Changing your email asks for your password',
            'body' => "To change your email address in your profile, you now enter your current password.\n\nOn the Security page, changes to two-factor sign-in and passkeys ask for your password again if you last confirmed it a while ago.",
            'link' => ['route' => 'profile.edit', 'label' => 'Open your profile'],
        ],
        [
            'date' => '2026-11-16',
            'category' => 'feature',
            'title' => 'Review suggested shops from your dashboard',
            'body' => "Click the plus next to a suggested shop on your dashboard to check it right there. You see your product and the shop's page side by side, with photo, size and price, so you can tell if it's the same product.\n\nAdd the shop, mark it as a different product, or skip it. The next suggestion opens straight away, so you can go through them all in one go.",
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-11-16',
            'category' => 'feature',
            'title' => 'Add a pack size on the product page',
            'body' => "When a shop doesn't say how much is in its pack, the product page now shows Add the size next to that shop. Type the number and pick the unit, for example 36 and pieces, and that shop gets a price per kilo, litre or piece, so it can count as the best value.",
        ],
        [
            'date' => '2026-10-26',
            'category' => 'feature',
            'title' => 'Upcoming deals at Aldi, Dirk, DekaMarkt and Jumbo',
            'body' => "Next week's offers at Aldi, Dirk, DekaMarkt and Jumbo now show on a product before they start, like AH bonus deals already did. You see the deal and the days it runs. Your price alerts keep using today's price until the offer starts.\n\nAldi products no longer show their regular price as a deal.",
        ],
        [
            'date' => '2026-10-24',
            'category' => 'fix',
            'title' => 'Right deal dates at Spar and Lidl',
            'body' => "Spar products no longer show a deal that isn't there. At Lidl, an offer that runs this week keeps its end date, even when the shop already lists a later offer for the same product.",
        ],
        [
            'date' => '2026-10-24',
            'category' => 'feature',
            'title' => 'Price alerts follow the pack you buy',
            'body' => "Your price alert is now one price per kilo, litre or piece, so a single bar can't trigger an alert meant for a 12-pack. On a product's edit page, pick the pack you buy and set a price, a percentage off today's best, or an amount off.\n\nNo pack size known? Set a price for one shop's pack, or enter how much is in it.",
        ],
        [
            'date' => '2026-10-23',
            'category' => 'feature',
            'title' => 'Find a product by its name',
            'body' => "Track a product now takes a name as well as a link. Type what you buy and pick it from the matching supermarket and bol.com products, each with its photo and price.\n\nNot in the list? Search the web for it, or paste the product's link.",
            'link' => ['route' => 'app.products.create', 'label' => 'Track a product'],
        ],
        [
            'date' => '2026-10-23',
            'category' => 'feature',
            'title' => 'Track a product from your dashboard',
            'body' => "The Track a product button is now on your dashboard too, in the same spot as on your product list. Ideas for what else to track sit next to it.\n\nThe product and savings counts at the top are gone. Your savings by month are still on the Stats page.",
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-10-19',
            'category' => 'fix',
            'title' => 'Sets and multipacks get the right size',
            'body' => "A title like \"350 ml, set of 4\" or \"Pack of 24\" now counts every item in the pack, so a set no longer looks four times dearer than a single one.\n\nWhen shops sell the same item in different counts, you also see what one item costs. For things like glasses and kitchenware, that price leads.",
        ],
        [
            'date' => '2026-10-18',
            'category' => 'feature',
            'title' => 'A category for insect and pest control',
            'body' => "Mosquito plug-ins, insect spray, ant bait and traps now have their own category under Household & cleaning. Before, they ended up with the air fresheners.",
        ],
        [
            'date' => '2026-10-18',
            'category' => 'feature',
            'title' => 'Give your products a category in one click',
            'body' => "Products without a category now show up on your dashboard. Pick one from the menu, or click \"Use it\" when DipCatch has a guess. With Pro, \"Suggest a category\" asks for one on the spot.\n\nThe product page shows that guess too.",
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-10-18',
            'category' => 'fix',
            'title' => 'Right prices for AH deals and Jumbo packs',
            'body' => "An AH offer such as 1 + 1 gratis now counts from the day its week starts, even when we saw it announced before. Jumbo products like \"8 Stuks 200 g\" now get the right pack size, so their price per kilo is right too.",
        ],
        [
            'date' => '2026-10-17',
            'category' => 'feature',
            'title' => 'Simpler alert step when you add a product',
            'body' => "The suggested alert is now one of the choices in the price list, as on the edit page. DipCatch only asks which pack you buy when shops sell different sizes.\n\nWhile it picks a category for a new product, the product page says so.",
            'link' => ['route' => 'app.products.create', 'label' => 'Track a product'],
        ],
        [
            'date' => '2026-10-17',
            'category' => 'fix',
            'title' => 'Fixes for Luxplus, search and categories',
            'body' => "Luxplus now shows the price you pay without a membership, and the right pack size. Search ignores accents, so \"andrelon\" finds Andrélon. Granola, vegetarian cordon bleu and falafel get the right category more often.",
        ],
        [
            'date' => '2026-10-14',
            'category' => 'fix',
            'title' => 'No more repeat price alerts',
            'body' => "You could get the same alert twice for the same price, for example after a shop was out of stock for a moment. Now an alert only comes again when the price drops further, or after a week.",
        ],
        [
            'date' => '2026-10-14',
            'category' => 'feature',
            'title' => 'Shops go by their names',
            'body' => "Your products now show each shop by the name you know, like Jumbo or Albert Heijn, instead of its web address. Hover over a shop to see the address.\n\nA shop DipCatch doesn't know a name for keeps its address.",
        ],
        [
            'date' => '2026-10-13',
            'category' => 'feature',
            'title' => 'See if today\'s price is a good one',
            'body' => "Each shop on a product page now shows whether today's price is good, normal or high for that shop, based on its last 90 days. Hover the label for the usual price range. When a shop hits its lowest price in 90 days, the page and your alerts say so.\n\nA shop gets a label once it has about a month of prices.",
            'image' => ['src' => 'changelog/price-verdict.png', 'alt' => 'The shop comparison on a product page: Albert Heijn marked Good price and Lowest in 90 days, Jumbo Normal price, plus.nl High price, and Dirk with no label yet.'],
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-10-13',
            'category' => 'feature',
            'title' => 'Where to shop this week skips usual prices',
            'body' => "Where to shop this week on your dashboard now counts a product only when it's worth buying now: on offer, at your alert price, or at a good price. A product at its usual price won't send you to a shop anymore. Best buys here on the Products page uses the same rule.",
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-10-09',
            'category' => 'feature',
            'title' => 'Search now finds shops and categories',
            'body' => "The search at the top of the app now finds shops and categories too. Type Jumbo or Pets to open just those products. Results sit under headings and appear sooner.\n\nOn the Products page, searching for a shop or category offers to filter by it.",
            'image' => ['src' => 'changelog/search-shops-categories.png', 'alt' => 'The search at the top of the app with "pet" typed: the shop Pets Place, the category Pets, and cat food and cat litter under Products.'],
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-10-08',
            'category' => 'fix',
            'title' => 'Only deals worth taking under "Worth a look"',
            'body' => 'A deal that ends soon now shows on your dashboard only when that shop is still the cheapest place to buy. If another shop beats the deal, it stays off the list.',
        ],
        [
            'date' => '2026-10-07',
            'category' => 'pro',
            'title' => 'Switch on AI help where you need it',
            'body' => "With Pro, DipCatch now offers its AI help right where you'd do the work yourself: when you add shops, check a pack size, set an alert or pick a category. One click switches it on.\n\nJust got Pro? DipCatch asks once whether you want it on.",
            'link' => ['route' => 'product-features.edit', 'label' => 'Open Product features'],
        ],
        [
            'date' => '2026-10-07',
            'category' => 'feature',
            'title' => 'Shop suggestions for your country',
            'body' => "With Pro, DipCatch now finds shops on the web that sell to shoppers in your country, not just in the Netherlands. It takes your country from your timezone, and you can change it in Settings, under Profile.\n\nThis works for products priced in your country's money too, like kronor or pounds. Dutch supermarkets and bol.com are only suggested when your country is the Netherlands.",
            'link' => ['route' => 'profile.edit', 'label' => 'Open your settings'],
        ],
        [
            'date' => '2026-10-07',
            'category' => 'pro',
            'title' => 'Public links are now part of Pro',
            'body' => "Making a new public link for a product now needs Pro. Links you already shared keep working, and you can still replace or stop them.\n\nThe new Pro page shows everything Pro adds, AI checks included.",
            'link' => ['route' => 'app.pro', 'label' => 'See what Pro adds'],
        ],
        [
            'date' => '2026-10-07',
            'category' => 'pro',
            'title' => 'See every price change on a product',
            'body' => "With Pro, the product page lists each change of the lowest price under the chart, with the shop and what DipCatch did about it.\n\nWhen a price drops sharply, DipCatch checks the shop again before it alerts you. If the low price is gone by then, the list shows that it caught a wrong price.",
            'image' => ['src' => 'changelog/price-changes.png', 'alt' => 'The price chart of a product with the list of price changes under it. Each change shows the shop and what DipCatch did, such as a price alert or a wrong price it caught.'],
        ],
        [
            'date' => '2026-10-07',
            'category' => 'feature',
            'title' => 'Shops by the piece and by weight compared together',
            'body' => "When some shops sell a product by the piece and others by weight, DipCatch now compares them all in one unit. Fish fingers, for example, now compare every shop per kilo.\n\nIf your alert price was set in the other unit, it's converted for you. If it can't be, the product page shows it as paused.",
        ],
        [
            'date' => '2026-10-06',
            'category' => 'shop',
            'title' => 'Willys and Hemköp in Sweden',
            'body' => 'You can now track products at willys.se and hemkop.se. DipCatch reads the shelf price and any offer everyone gets, but not prices that are only for members.',
        ],
        [
            'date' => '2026-10-06',
            'category' => 'shop',
            'title' => 'dm in Germany and Austria',
            'body' => 'You can now track products at dm.de and dm.at. Paste a product link and DipCatch reads the price.',
        ],
        [
            'date' => '2026-10-06',
            'category' => 'fix',
            'title' => 'Correct prices at Zooplus and Bitiba',
            'body' => "Zooplus and Bitiba prices sometimes showed the repeat-order or zooclub price. DipCatch now shows what you pay for a one-off order, so some of these prices will go up a bit.\n\nWhen a shop takes a product off its site, DipCatch no longer shows another product's price in its place.",
        ],
        [
            'date' => '2026-10-05',
            'category' => 'fix',
            'title' => 'Sold-out products at more web shops',
            'body' => 'DipCatch now sees when a product is sold out at more web shops, such as plusjevoordeel.nl. A shop that has run out no longer counts as the cheapest place to buy.',
        ],
        [
            'date' => '2026-10-05',
            'category' => 'feature',
            'title' => 'A clearer dashboard',
            'body' => "Your dashboard now opens with what's worth buying: the shops where several of your products are cheapest and something is on offer, then products at your alert price and the biggest drops.\n\nSuggested shops and things to check are in a column on the right.",
            'video' => 'dashboard',
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-10-05',
            'category' => 'fix',
            'title' => 'Prices for Lidl groceries',
            'body' => "Lidl's website doesn't list prices for groceries, so adding a Lidl grocery link used to fail. DipCatch now uses Lidl's regular shelf price from a daily price list. If DipCatch can't tell for sure that a price belongs to your product, it leaves it out.\n\nIn-store deals don't show yet.",
        ],
        [
            'date' => '2026-10-05',
            'category' => 'fix',
            'title' => 'No more suggested shops from abroad',
            'body' => 'The barcode search sometimes suggested French, German or Slovenian shops. Suggested shops are now only ones that sell to shoppers in the Netherlands.',
        ],
        [
            'date' => '2026-10-04',
            'category' => 'feature',
            'title' => 'More shops under "Also sold at"',
            'body' => "When DipCatch looks for other shops that sell your product, it now searches by barcode too. That finds shops that give the product a different name, which many online drugstores do.\n\nYou can also track prices at eFarma now.",
        ],
        [
            'date' => '2026-10-04',
            'category' => 'fix',
            'title' => 'Poiesz deals now show up',
            'body' => "DipCatch now sees deals at Poiesz. You get the price before the discount and the day the deal ends.\n\n1+1 gratis deals at Poiesz now count toward the price. Before, those products were tracked at the full price.",
        ],
        [
            'date' => '2026-10-03',
            'category' => 'feature',
            'title' => 'Keep a suggested shop as a link',
            'body' => "Some suggested shops, like PLUS and Hoogvliet, can't be price-checked yet. Under \"Also sold at\" they now have an \"Add as link\" button, so the page stays one click away on your product.\n\nA link has no price and never counts as the cheapest. If DipCatch can read the page later, it starts tracking it by itself.",
        ],
        [
            'date' => '2026-10-02',
            'category' => 'pro',
            'title' => 'AI reads a missing pack size',
            'body' => "With Pro and the AI check on, DipCatch now asks the AI when a shop's page doesn't say how much is in the pack. When it's sure, that shop's price per piece or kilo counts like any other, marked \"size checked by AI\".",
            'link' => ['route' => 'product-features.edit', 'label' => 'Open product features'],
        ],
        [
            'date' => '2026-10-02',
            'category' => 'fix',
            'title' => 'No more suggestions for pages that are gone',
            'body' => "Shop suggestions no longer link to supermarket pages a shop has taken down. DipCatch checks Dirk's range every day, and SPAR and Poiesz pages when it suggests them. If you paste a link to a product a shop no longer lists, it now tells you that, instead of saying it couldn't read a price.\n\nDeals on BENU Shop, like 1+1 gratis, now count toward the price.",
        ],
        [
            'date' => '2026-10-02',
            'category' => 'feature',
            'title' => 'Your products in three groups',
            'body' => 'Sorted by biggest drop, your products now come in three groups: the ones at your alert price, the ones on discount at a shop, and the rest. A product with a shop deal no longer ends up under "No discount right now".',
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-10-02',
            'category' => 'fix',
            'title' => 'Better suggested alerts during a deal',
            'body' => "When a shop already has a big deal, the suggested alert now sits between that deal and the usual discount, instead of far above what the shop just charged. A shop that is usually much cheaper than the rest no longer sets the bar. DipCatch also reads Dirk's \"was\" prices now.",
        ],
        [
            'date' => '2026-10-02',
            'category' => 'feature',
            'title' => 'Faster shop suggestions',
            'body' => 'With Pro, finding more shops for a product is faster now. They come in one by one, so you can look at the first ones while DipCatch keeps searching.',
            'link' => ['route' => 'app.products.create', 'label' => 'Add a product'],
        ],
        [
            'date' => '2026-10-01',
            'category' => 'shop',
            'title' => 'bol.com in your shop suggestions',
            'body' => "DipCatch now suggests bol.com for the products you track, with bol.com's current price. Add it like any other shop.\n\nPasting a bol.com link yourself works now too.",
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-10-01',
            'category' => 'feature',
            'title' => 'Add a product in three steps',
            'body' => "Adding a product now takes three short steps: the product, the shops to compare, and your alert.\n\nDipCatch also suggests an alert that fits the product, so you don't have to guess a good price. You'll see it on the last step and when you edit a product.",
            'link' => ['route' => 'app.products.create', 'label' => 'Add a product'],
        ],
        [
            'date' => '2026-10-01',
            'category' => 'feature',
            'title' => 'More shop suggestions through Klarna',
            'body' => "With Pro, DipCatch now also finds shops through Klarna, so you get more shop suggestions. When a shop sells a different pack size, you see the price per kilo or litre to compare.\n\nKlarna itself no longer shows up as your cheapest shop, since you can't buy there.",
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-10-01',
            'category' => 'pro',
            'title' => 'Price per kilo alerts are now free',
            'body' => "You can now set a target price per kilo, litre or piece on the free plan. DipCatch lets you know when any shop goes below it, whatever the pack size.\n\nSaved one earlier, when it was Pro only? It works now.",
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-09-30',
            'category' => 'feature',
            'title' => 'Check a shop page before you add it',
            'body' => "When you add a shop, you now see its page next to the product you already track, so you can check it's the same thing. Differences in the name are highlighted, and a green badge shows when the barcode or pack matches.",
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
        [
            'date' => '2026-09-30',
            'category' => 'shop',
            'title' => 'Seven new shops for electronics, DIY and toys',
            'body' => 'DipCatch now reads MediaMarkt, Expert, Megekko, Intertoys, Prénatal, Hubo and Toolstation. Paste a product link from any of them to start tracking it.',
            'link' => ['route' => 'shops', 'label' => 'See all supported shops'],
        ],
        [
            'date' => '2026-09-30',
            'category' => 'feature',
            'title' => 'Is that "was" price real?',
            'body' => 'Some shops show a deal as "was €12.99, now €9.99" while the product cost €9.99 last week. When DipCatch saw a lower price at that shop in the month before, the product page now tells you.',
        ],
        [
            'date' => '2026-09-30',
            'category' => 'feature',
            'title' => 'Stop suggestions from a shop you never use',
            'body' => "Pick \"Don't suggest\" in the Hide menu on a product page, or in the menu on a dashboard card. That shop then drops out of the suggestions for all your products. Shops you already track keep working as before.\n\nChanged your mind? Settings, Product features lists the shops you hid, each with Show again.",
            'link' => ['route' => 'product-features.edit', 'label' => 'Open Product features'],
        ],
        [
            'date' => '2026-09-30',
            'category' => 'feature',
            'title' => 'Suggested shops on your dashboard',
            'body' => 'The dashboard now lists other shops that sell your products, next to "Worth a look". Each one shows its price and how sure DipCatch is that it\'s the same product. Open the page to check, or press Add to set up the shop.',
            'image' => ['src' => 'changelog/suggested-shops.png', 'alt' => 'The suggested shops card on the dashboard: two products, each with another shop that sells it, its price and how close the match is.'],
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-09-30',
            'category' => 'pro',
            'title' => 'Find more shops that sell your products',
            'body' => 'With the AI shop check on, DipCatch now searches the web for other shops that sell your products. Pages that match show up under "Also sold at" on the product page, where you can add them or hide them.',
            'image' => ['src' => 'changelog/also-sold-at.png', 'alt' => 'The Also sold at panel on a product page, with a shop found on the web and buttons to open, add or hide it.'],
            'link' => ['route' => 'product-features.edit', 'label' => 'Open Product features'],
        ],
        [
            'date' => '2026-09-29',
            'category' => 'feature',
            'title' => 'The pack price comes first',
            'body' => 'A product now shows the price of the pack, with the price per kilo or litre under it, as long as every shop sells the same pack. When the shops sell different sizes, the price per unit comes first, so you can compare them fairly.',
        ],
        [
            'date' => '2026-09-29',
            'category' => 'feature',
            'title' => 'See how much of your plan you use',
            'body' => 'Plan & billing now shows how many products you track and how many you have left, and what your plan gives you for shops per product, price checks and price history. On Free, it also shows what Pro adds.',
            'link' => ['route' => 'app.billing', 'label' => 'Open Plan & billing'],
        ],
        [
            'date' => '2026-09-29',
            'category' => 'feature',
            'title' => 'All your settings in one place',
            'body' => 'Notifications and the AI features now have their own tabs in Settings, next to your profile. Your timezone and currency moved to the profile tab. Old links to the notifications page still work.',
            'link' => ['route' => 'profile.edit', 'label' => 'Open Settings'],
        ],
        [
            'date' => '2026-09-29',
            'category' => 'fix',
            'title' => 'Fewer wrong shop suggestions',
            'body' => "You'll see fewer suggested shops that sell a different product with a similar name.",
        ],
        [
            'date' => '2026-09-29',
            'category' => 'feature',
            'title' => 'Search everything from the header',
            'body' => "The search in the header now finds every product you track, not just the newest eight, with its photo, best price and shop. It finds the settings pages and other parts of the app too.\n\nNothing found? A link under the results lets you tell us what you were looking for.",
            'image' => ['src' => 'changelog/header-search.png', 'alt' => 'The header search with the word settings typed in, listing the settings pages.'],
        ],
        [
            'date' => '2026-09-29',
            'category' => 'feature',
            'title' => 'Use your shopping list from Claude or ChatGPT',
            'body' => 'If you\'ve connected an AI assistant under Connections, it can now read your shopping list, add several products in one go, and take them off again. The Products page also has a new switch that shows only what\'s on your list.',
            'link' => ['route' => 'app.connections', 'label' => 'Connect an assistant'],
        ],
        [
            'date' => '2026-09-29',
            'category' => 'pro',
            'title' => 'Check a new shop before you add it',
            'body' => 'Pro members can switch on an AI check under Settings, Product features. When you add a shop, it compares the page with the shops you already track and warns you if the product or the pack size looks different. It stays off until you turn it on.',
            'link' => ['route' => 'product-features.edit', 'label' => 'Open Product features'],
        ],
        [
            'date' => '2026-09-28',
            'category' => 'feature',
            'title' => 'Ideas for what else to track',
            'body' => 'Most people start with the one product they came for. The dashboard now has a checklist of things you probably buy again and again: toilet paper, pet food, dishwasher tablets, nappies, printer ink and more. An idea ticks itself off once you track a product that fits, and each one tells you which shops work well for it.',
            'image' => ['src' => 'changelog/tracking-ideas.png', 'alt' => 'The checklist of things people buy again and again, grouped as food and drinks, household, personal care and more.'],
            'link' => ['route' => 'app.dashboard', 'label' => 'Go to your dashboard'],
        ],
        [
            'date' => '2026-09-28',
            'category' => 'feature',
            'title' => 'A shopping list for all your shops',
            'body' => "Add a product to your shopping list from its page or its card. The list puts each product under the shop where it's the best buy right now, so you know where to go. Tick items off as you shop.\n\nNot going to one of the shops this week? Skip it, and its products move to the next best shop. When you print the list, it only shows what you still need. You can also tick items off from the list icon in the header.",
            'video' => 'shopping-list',
            'link' => ['route' => 'app.shopping-list', 'label' => 'Open your shopping list'],
        ],
        [
            'date' => '2026-09-27',
            'category' => 'feature',
            'title' => 'See what to buy at each shop',
            'body' => 'On the Products page, pick a shop and switch on "Best buys here". You\'ll see only the products that are the best buy at that shop right now. On the dashboard, the shop name and the number of best buys open the same list.',
            'video' => 'best-buys-here',
            'link' => ['route' => 'app.products.index', 'label' => 'Open your products'],
        ],
    ],

];
