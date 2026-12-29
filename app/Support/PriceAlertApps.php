<?php declare(strict_types=1);

namespace App\Support;

use App\Billing\Entitlements;
use App\Billing\Plan;
use Illuminate\Support\Carbon;

/**
 * The apps on the comparison page, ours included.
 *
 * Everything said about another app comes from its own website or from an
 * article about it, and was true on {@see self::CHECKED_ON}. Check every row
 * again before you move that date.
 *
 * @phpstan-type AlertApp array{name: string, url: string, ours: bool, bestFor: string, about: string, note: string, shops: string, alert: string, channel: string, cost: string}
 */
final class PriceAlertApps
{
    public const string PUBLISHED_ON = '2026-12-29';

    public const string CHECKED_ON = '2026-12-29';

    public static function checkedOn(): string
    {
        return Carbon::parse(self::CHECKED_ON)->translatedFormat('j F Y');
    }

    public static function description(): string
    {
        return __('Ten apps and websites that tell you when a price drops, compared by shops, type of alert and cost. For groceries, electronics, pet food and more.');
    }

    /**
     * @return list<AlertApp>
     */
    public static function all(): array
    {
        return [
            [
                'name' => 'DipCatch',
                'url' => MarketingUrl::to('home'),
                'ours' => true,
                'bestFor' => __('Buying your regular products when the price drops, without checking prices yourself'),
                'about' => __('For the things you buy again and again. Paste a product link once and add other shops that sell the same thing. DipCatch checks the prices every day and tells you when one drops, so you know when to buy. It compares per kilo, litre or piece, so you see which shop is really cheapest. Most webshops work, in the Netherlands and abroad.'),
                'note' => __('You add the products yourself, and the price history starts on that day. Some shops, such as Etos and Kruidvat, do not let us read their prices.'),
                'shops' => __('Most webshops, by link'),
                'alert' => __('Big drop, or a price you choose'),
                'channel' => __('Email, app or browser'),
                'cost' => self::ownCost(),
            ],
            [
                'name' => 'Mandje',
                'url' => 'https://mijnmandje.nl/',
                'ours' => false,
                'bestFor' => __('Supermarket offers on your phone'),
                'about' => __('Compares ten supermarkets, including Albert Heijn, Jumbo, Lidl and Plus. Mark a product as a favourite and you get a message when it is on offer. The app also shows the price per kilo and how the price has moved.'),
                'note' => __('It only covers supermarkets. We found nothing on its website about choosing your own price for an alert.'),
                'shops' => __('Ten supermarkets'),
                'alert' => __('A favourite is on offer'),
                'channel' => __('Message on your phone'),
                'cost' => __('Free, with an account'),
            ],
            [
                'name' => 'Besparro',
                'url' => 'https://besparro.com/',
                'ours' => false,
                'bestFor' => __('Choosing your own price at supermarkets'),
                'about' => __('Compares thirteen supermarkets, including Albert Heijn, Jumbo and Dirk. You can get an alert at your own price, at a percentage off, at any drop or when a product is on offer. You can also set alerts from Claude.'),
                'note' => __('It only covers supermarkets, and Lidl only for its weekly offers. You install it from your browser, not from an app store.'),
                'shops' => __('Thirteen supermarkets'),
                'alert' => __('A price you choose, any drop or an offer'),
                'channel' => __('Email or browser'),
                'cost' => __('Free, with an account'),
            ],
            [
                'name' => 'Allesupers',
                'url' => 'https://allesupers.nl/',
                'ours' => false,
                'bestFor' => __('Comparing supermarket prices without an account'),
                'about' => __('A website that compares nine supermarkets. You can look up prices without an account. Save a product as a favourite and you hear about it when the price drops. Every product page shows the price history.'),
                'note' => __('Lidl is not one of the nine supermarkets. It is a website, so there is no app to install.'),
                'shops' => __('Nine supermarkets'),
                'alert' => __('A favourite gets cheaper'),
                'channel' => __('Not stated on the website'),
                'cost' => __('Free'),
            ],
            [
                'name' => 'PrijsProfeet',
                'url' => 'https://www.prijsprofeet.nl/',
                'ours' => false,
                'bestFor' => __('Offers from smaller supermarket chains too'),
                'about' => __('Collects the offers of about twenty supermarket chains, including Nettorama and Boon’s Markt. You can also ask ChatGPT or Claude about them.'),
                'note' => __('It only covers supermarkets. You cannot set its alerts from ChatGPT or Claude yet.'),
                'shops' => __('About twenty supermarket chains'),
                'alert' => __('A product you follow gets cheaper'),
                'channel' => __('Email or browser'),
                'cost' => __('Free'),
            ],
            [
                'name' => 'Tweakers Pricewatch',
                'url' => 'https://tweakers.net/pricewatch/',
                'ours' => false,
                'bestFor' => __('Electronics and computer parts'),
                'about' => __('Compares more than 3,000 shops. You enter a price on the product page and get an email when a shop goes below it. The price history is on the same page.'),
                'note' => __('It focuses on electronics, so it is less useful for everyday shopping.'),
                'shops' => __('More than 3,000 shops'),
                'alert' => __('Below a price you choose'),
                'channel' => __('Email'),
                'cost' => __('Free, no account needed'),
            ],
            [
                'name' => 'Voerprijs',
                'url' => 'https://voerprijs.nl/',
                'ours' => false,
                'bestFor' => __('Dog and cat food'),
                'about' => __('Compares food and care products for pets at 24 shops, including Zooplus, Medpets, bol.com and Amazon.nl. You choose a price and get an email when a product goes below it.'),
                'note' => __('It only covers products for pets.'),
                'shops' => __('24 shops'),
                'alert' => __('Below a price you choose'),
                'channel' => __('Email'),
                'cost' => __('No account needed'),
            ],
            [
                'name' => 'Pricefolio',
                'url' => 'https://www.pricefol.io/',
                'ours' => false,
                'bestFor' => __('Finding one product at many Dutch shops'),
                'about' => __('Compares about 2,000 Dutch shops, including bol.com, Coolblue and MediaMarkt. You get an email when the price drops, or only when it goes below a price you choose. There is a website and an app for iPhone and Android.'),
                'note' => __('The free plan covers five products and checks prices every 48 hours.'),
                'shops' => __('About 2,000 Dutch shops'),
                'alert' => __('Any real drop, or a price you choose'),
                'channel' => __('Email'),
                'cost' => __('Free for 5 products, then from €2.99 a month'),
            ],
            [
                'name' => 'Whisprice',
                'url' => 'https://www.whisprice.com/nl',
                'ours' => false,
                'bestFor' => __('A wish list with clothes and beauty products'),
                'about' => __('An app for iPhone and Android. You paste links from webshops such as Zalando, ASOS, Douglas and bol.com, and get a message when the price drops. It also shows the price history.'),
                'note' => __('There are paid plans too. We could not find on its website what the free version includes.'),
                'shops' => __('Many webshops, by link'),
                'alert' => __('The price drops'),
                'channel' => __('Message on your phone'),
                'cost' => __('Free to start, with paid plans'),
            ],
            [
                'name' => 'Consumentenbond Prijsalert',
                'url' => 'https://www.consumentenbond.nl/uitgelicht/prijsalert',
                'ours' => false,
                'bestFor' => __('Members of the Consumentenbond'),
                'about' => __('You choose a price on the product page of the Consumentenbond. When the price drops to it, you get an email and a message in the app.'),
                'note' => __('You need a paid membership: Kies & Koop or Volledig & Vertrouwd. The alert is not available for every product.'),
                'shops' => __('Various webshops'),
                'alert' => __('A price you choose'),
                'channel' => __('Email and app'),
                'cost' => __('Part of a paid membership'),
            ],
        ];
    }

    /**
     * @return list<array{q: string, a: string}>
     */
    public static function faq(): array
    {
        return [
            ['q' => __('What is the best price alert app?'), 'a' => __('That depends on what you buy. For supermarket offers on your phone, look at Mandje. For electronics, Tweakers Pricewatch is a good start. If you want to buy your regular products when the price drops, without checking prices yourself, we made DipCatch for that.')],
            ['q' => __('Are price alert apps free?'), 'a' => __('Most are free to start with. Mandje, Besparro, Allesupers and PrijsProfeet are free. DipCatch, Pricefolio and Whisprice also have paid plans. The alert from the Consumentenbond is part of a paid membership.')],
            ['q' => __('Which app follows prices at Albert Heijn and Jumbo?'), 'a' => __('Mandje, Besparro, Allesupers, PrijsProfeet and DipCatch all do. Mandje tells you when a favourite is on offer. In Besparro and DipCatch you can also choose the price you want to pay. DipCatch compares with webshops such as bol.com too.')],
            ['q' => __('Which app follows prices at bol.com?'), 'a' => __('DipCatch, Pricefolio and Whisprice do. Voerprijs does too, for pet products.')],
        ];
    }

    private static function ownCost(): string
    {
        $products = Entitlements::of(Plan::Free)->maxProducts();

        return $products === null
            ? __('Free to start, with paid plans')
            : __('Free for :count products, paid plan for more', ['count' => $products]);
    }
}
