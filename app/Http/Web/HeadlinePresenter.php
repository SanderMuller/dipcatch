<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Models\Product;
use App\Support\HeadlinePrice;
use App\Support\MoneyFormatter;
use App\Support\UnitWord;

final class HeadlinePresenter
{
    /**
     * The figure a card leads with. The old figure shows only in the basis of
     * the headline: a struck pack price beside a pack headline, "Was €x/kg"
     * beside a per-kilo headline. A drop measured in another basis shows no
     * old figure, because "Was €12" beside "€0.0275 /piece" compares two
     * different things. Its badge says which basis it was measured in.
     *
     * @return array{text: string, active: bool, was: ?array{text: string, struck: bool, title: ?string}, drop: ?array{percent: int, measured: string}}
     */
    public static function price(Product $product, HeadlinePrice $headline): array
    {
        // A drop the price has climbed back out of reads as −0%: shown as none.
        $percent = $product->activeDropPercent();
        $drop = $percent > 0 ? $product->activeDrop() : null;
        $was = null;

        if ($drop !== null && $drop->comparison_unit === $headline->unit) {
            $items = $headline->leadsWithItems() ? $headline->packs->leadingItems() : null;
            $was = match (true) {
                $drop->comparison_unit === null && $drop->reference_price !== null => [
                    'text' => MoneyFormatter::format((string) $drop->reference_price, $drop->currency),
                    'struck' => true,
                    'title' => $drop->wasLabel(),
                ],
                $drop->comparison_unit === null => ['text' => $drop->wasLabel(), 'struck' => false, 'title' => null],
                $drop->reference_unit_price !== null => [
                    'text' => __('Was :price', ['price' => $items === null
                        ? MoneyFormatter::unitPrice((string) $drop->reference_unit_price, $drop->currency) . ' ' . UnitWord::labelFor($drop->comparison_unit)
                        : MoneyFormatter::each($items->fromUnitPrice((string) $drop->reference_unit_price), $drop->currency)]),
                    'struck' => false,
                    'title' => null,
                ],
                default => null,
            };
        }

        return [
            'text' => $headline->text(),
            'active' => $product->active,
            'was' => $was,
            'drop' => $drop === null ? null : [
                'percent' => $percent,
                'measured' => __('Measured :unit', ['unit' => UnitWord::forCode($drop->comparison_unit) ?? __('per pack')]),
            ],
        ];
    }
}
