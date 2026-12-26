<?php declare(strict_types=1);

namespace App\Http\Mobile;

use App\Support\ShoppingList;

/**
 * The app's shopping list. As in `MobilePresenter`, a field may be added but
 * never renamed, removed or given another meaning.
 */
final class MobileShoppingListPresenter
{
    /**
     * Grouped by the shop where each product is the best buy now. The group
     * without a shop holds what no shop sells now.
     *
     * @return array<string, mixed>
     */
    public static function present(ShoppingList $list): array
    {
        $groups = [];

        foreach ($list->groups as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $product = $item['product'];
                $headline = $item['headline'];
                // Without a shop the headline falls back to a last price nobody can pay.
                $buyable = $item['shop'] !== null;

                $items[] = [
                    'product_id' => $product->id,
                    'title' => $product->title,
                    'image_url' => $product->safeImageUrl(),
                    'price_text' => $buyable ? $headline->text() : null,
                    'price_note' => $buyable ? MobilePresenter::priceNote($headline) : null,
                    'crossed_off' => $item['crossedOff'],
                    // The app sends this back with a change, to name the entry it saw.
                    'listed_at' => $product->listed_at?->toIso8601ZuluString(),
                ];
            }

            $groups[] = [
                'shop' => MobilePresenter::shopName($group['shop']),
                'items' => $items,
            ];
        }

        return [
            'open_count' => $list->openCount,
            'crossed_off_count' => $list->crossedOffCount,
            'groups' => $groups,
        ];
    }
}
