<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Models\Shop;
use App\Models\User;
use App\Support\PackLine;
use App\Support\PromotionLabel;
use App\Support\ShoppingList;

/**
 * The shopping list page: what to buy, under the shop to buy it at.
 *
 * @phpstan-import-type Item from ShoppingList
 * @phpstan-import-type Group from ShoppingList
 */
final class ShoppingListPresenter
{
    /**
     * @param  list<string>  $skip  Hosts the user is not going to.
     * @return array<string, mixed>
     */
    public static function of(User $user, array $skip): array
    {
        $list = ShoppingList::forUser($user, $skip);
        $toBuyAt = array_column(array_filter($list->groups, static fn (array $group): bool => $group['host'] !== ''), 'open', 'host');

        return [
            'openCount' => $list->openCount,
            'crossedOffCount' => $list->crossedOffCount,
            'shopCount' => count(array_filter($toBuyAt)),
            // The number is what is listed under the shop, as its group says,
            // not every item it sells: a shop that sells an item another shop
            // has cheaper would otherwise count it too.
            'shops' => array_map(static fn (array $shop): array => [
                ...(array) ShopPresenter::name($shop['host']),
                'going' => ! in_array($shop['host'], $skip, strict: true),
                'toBuy' => $toBuyAt[$shop['host']] ?? 0,
            ], $list->shops),
            'groups' => array_map(self::group(...), $list->groups),
        ];
    }

    /**
     * @param  Group  $group
     * @return array<string, mixed>
     */
    private static function group(array $group): array
    {
        return [
            'shop' => $group['host'] === '' ? null : ShopPresenter::name($group['host']),
            'skipped' => $group['skipped'],
            'open' => $group['open'],
            'items' => array_map(self::item(...), $group['items']),
        ];
    }

    /**
     * @param  Item  $item
     * @return array<string, mixed>
     */
    private static function item(array $item): array
    {
        $product = $item['product'];
        // Details are for what is still to buy, at a shop that sells it.
        $isOpen = ! $item['crossedOff'];

        return [
            'id' => $product->id,
            'title' => $product->title,
            'image' => ProductPresenter::thumbnail($product),
            'crossedOff' => $item['crossedOff'],
            'price' => $item['shop'] === null ? null : $item['headline']->text(),
            'soldAt' => $isOpen && $item['skippedBest'] instanceof Shop ? ShopPresenter::name($item['skippedBest']->host) : null,
            'pack' => $isOpen ? self::pack($item) : null,
            'deal' => $isOpen ? PromotionLabel::runningDeal($item['shop']) : null,
        ];
    }

    /**
     * The pack behind a price per unit, or the price per unit of a pack price.
     *
     * @param  Item  $item
     */
    private static function pack(array $item): ?string
    {
        if ($item['shop'] === null) {
            return null;
        }

        $line = $item['headline']->isPerUnit() ? $item['headline']->packLine() : null;

        return $line === null ? $item['headline']->unitLine() : PackLine::format($line->price, $line->shop->currency, $line->size);
    }
}
