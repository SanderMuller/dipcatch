<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\ProPitch;
use App\Enums\AiFeature;
use App\Http\Web\Data\AlertItem;
use App\Http\Web\Data\Bell;
use App\Http\Web\Data\ListMenuItem;
use App\Http\Web\Data\ShoppingMenu;
use App\Models\Product;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\AffiliateLink;
use App\Support\MoneyFormatter;
use App\Support\NotificationPresenter;
use App\Support\ShoppingList;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The parts of the signed-in layout that depend on the account.
 */
final class ShellPresenter
{
    /** How many alerts the bell shows. */
    private const int ALERTS = 10;

    /** How many open items the list menu shows. The rest live on the list page. */
    private const int LIST_ITEMS = 8;

    /**
     * Whether a Pro hint may show, and what its button says. See {@see ProPitch}.
     */
    public static function proPitch(User $user): ?Data\ProPitch
    {
        $pitch = ProPitch::for($user);

        return $pitch === null ? null : new Data\ProPitch(
            canBuy: $pitch->canBuy,
            offersTrial: $pitch->offersTrial,
            buttonLabel: $pitch->buttonLabel(),
        );
    }

    /**
     * The AI features a Pro account has off, offered once in its life: the
     * browser reports that it opened the offer, and that stamps
     * `ai_offer_shown_at`. On every page, so it reaches each way into Pro: a
     * checkout, a trial, Pro given by an admin, and older accounts.
     *
     * @return list<Data\AiFeature>|null
     */
    public static function aiOffer(User $user): ?array
    {
        // Cheapest first: most page views stop at the stamp.
        if ($user->ai_offer_shown_at !== null || ! TypeSafeClient::configured()) {
            return null;
        }

        $offered = array_values(array_filter(
            AiFeature::cases(),
            static fn (AiFeature $feature): bool => ! $feature->isOn($user) && $feature->planAllows($user),
        ));

        return $offered === [] ? null : array_map(static fn (AiFeature $feature): Data\AiFeature => new Data\AiFeature(
            value: $feature->value,
            label: $feature->label(),
            does: array_values($feature->does()),
        ), $offered);
    }

    public static function bell(User $user): Bell
    {
        $notifications = $user->notifications()->latest()->limit(self::ALERTS)->get();
        $products = NotificationPresenter::productsFor($user, $notifications);

        return new Bell(
            unreadCount: $user->unreadNotifications()->count(),
            items: array_values($notifications->map(static function (DatabaseNotification $notification) use ($products): AlertItem {
                $alert = NotificationPresenter::present($notification);
                $product = $products->get((string) NotificationPresenter::productId($notification));

                return new AlertItem(
                    id: $notification->id,
                    unread: $notification->read_at === null,
                    ago: $notification->created_at?->diffForHumans(),
                    hasProduct: $product instanceof Product,
                    image: $product instanceof Product ? ProductPresenter::thumbnail($product) : null,
                    title: $alert['title'],
                    body: $alert['body'],
                    url: $alert['url'],
                    host: $alert['host'],
                    price: $alert['price'],
                    pack: $alert['pack'],
                    unitFigure: $alert['unitFigure'],
                    leadsWithUnit: $alert['leadsWithUnit'],
                    change: $alert['change'],
                    target: $alert['target'],
                    betterValue: $alert['betterValue'],
                    bundleLabel: $alert['bundleLabel'],
                    regularPrice: $alert['bundleLabel'] === null ? null : MoneyFormatter::format($alert['singleItemPrice'], $alert['currency'] ?? 'EUR'),
                    alsoCheck: $alert['alsoCheck'],
                );
            })->all()),
        );
    }

    /**
     * The list icon beside the bell: how much is left to buy, and the first
     * few items. A fixed number of queries whatever the list's size.
     */
    public static function shoppingMenu(User $user): ShoppingMenu
    {
        // Every id with its state in one query: the menu keeps the items
        // crossed off in it on show, and must drop one that left the list.
        $listed = Product::query()
            ->where('user_id', $user->id)
            ->onShoppingList()
            ->toBase()
            ->get(['id', 'list_checked_at']);

        $crossed = $listed->whereNotNull('list_checked_at');
        $openCount = $listed->count() - $crossed->count();

        $open = $openCount === 0 ? [] : Product::query()
            ->where('user_id', $user->id)
            ->onShoppingList()
            ->whereNull('list_checked_at')
            ->with(['cheapestShop', 'shops'])
            ->oldest('listed_at')
            ->orderBy('id')
            ->limit(self::LIST_ITEMS)
            ->get()
            ->all();

        return new ShoppingMenu(
            listedCount: $listed->count(),
            openCount: $openCount,
            crossedIds: array_values(array_filter($crossed->pluck('id')->all(), is_string(...))),
            items: array_values(array_map(static function (Product $product): ListMenuItem {
                $item = ShoppingList::item($product);

                return new ListMenuItem(
                    id: $product->id,
                    title: $product->title,
                    image: ProductPresenter::thumbnail($product),
                    detail: $item['shop'] === null
                        ? __('No shop sells this now')
                        : $item['headline']->text() . ' · ' . $item['shop']->displayName(),
                    listedAt: $product->listed_at?->getTimestamp() ?? 0,
                );
            }, $open)),
        );
    }

    /**
     * The shops whose links earn a commission, for the footer.
     *
     * @return list<string>
     */
    public static function affiliateShops(): array
    {
        return array_values(AffiliateLink::shops());
    }
}
