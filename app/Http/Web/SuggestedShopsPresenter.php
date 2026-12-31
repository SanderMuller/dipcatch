<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\AiFeature;
use App\Enums\AiPromptPlace;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopDiscovery\DiscoveryReach;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\DashboardSuggestions;
use App\Support\MoneyFormatter;
use App\Support\TitleDiff;
use App\Support\UnitWord;
use Carbon\CarbonImmutable;

/**
 * Suggested shops across the account's products, on the dashboard.
 *
 * @phpstan-type SuggestionRow array{product: Product, shop: string, host: string, url: string, name: string, unitPrice: ?string, packPrice: ?string, checkedOn: ?CarbonImmutable, barcode: bool, chance: ?float, otherSize: ?string, viaKlarna: bool, ...}
 */
final readonly class SuggestedShopsPresenter
{
    /** From this chance on, a match reads as sure. */
    private const float SURE_FROM = 0.85;

    public function __construct(
        private DashboardSuggestions $suggestions,
        private DiscoveryReach $reach,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $aiChecked = $user->wantsShopChecks();
        $products = [];

        foreach ($this->suggestions->forUser($user) as $row) {
            $products[$row['product']->id] ??= [...self::product($row['product']), 'shops' => []];
            $products[$row['product']->id]['shops'][] = self::shop($row, $aiChecked);
        }

        return [
            'aiChecked' => $aiChecked,
            'products' => array_values($products),
            // What Pro would find, where the web search is switched on here.
            'offersPro' => TypeSafeClient::configured(),
            'aiPrompt' => ! $aiChecked && AiFeature::ShopChecks->planAllows($user) && $this->couldSearchFor($user)
                ? AiPromptPresenter::at(AiPromptPlace::DashboardSuggestions, $user)
                : null,
        ];
    }

    /** Whether discovery could search for one of the account's products. */
    private function couldSearchFor(User $user): bool
    {
        $currency = DiscoveryReach::currencyFor($user);

        return $currency !== null
            && $this->reach->covers($user, $currency)
            && $user->products()->where('currency', $currency)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private static function product(Product $product): array
    {
        $cheapest = $product->cheapestShop;

        return [
            ...DashboardPresenter::tile($product),
            'now' => $cheapest?->current_price === null ? null : __('Now :price at :shop', [
                'price' => MoneyFormatter::format($cheapest->current_price, $cheapest->currency ?? $product->currency),
                'shop' => $cheapest->displayName(),
            ]),
            'trackedAt' => array_values($product->shops->map(static function (Shop $shop): string {
                $pack = $shop->packSize();

                return $pack === null ? $shop->displayName() : $shop->displayName() . ' · ' . UnitWord::pack($pack);
            })->all()),
        ];
    }

    /**
     * @param  SuggestionRow  $row
     * @return array<string, mixed>
     */
    private static function shop(array $row, bool $aiChecked): array
    {
        return [
            'shop' => [...ShopPresenter::linkTo($row['host'], $row['url']), 'name' => $row['shop']],
            'title' => $row['name'],
            'price' => implode(' · ', array_filter([$row['unitPrice'], $row['packPrice']])),
            'priceSource' => match (true) {
                $row['checkedOn'] !== null => __('Price when checked on :date', ['date' => $row['checkedOn']->isoFormat('D MMM')]),
                $row['host'] === 'bol.com' => __('bol.com’s price at the last check'),
                default => __('Regular price from the daily dataset'),
            },
            'lead' => implode(' · ', array_filter([$row['otherSize'], $row['viaKlarna'] ? __('Found through Klarna') : null], is_string(...))),
            'match' => self::match($row, $aiChecked),
            // The names side by side: the words each one has alone.
            'words' => TitleDiff::marks($row['name'], $row['product']->title),
            'productWords' => TitleDiff::marks($row['product']->title, $row['name']),
        ];
    }

    /**
     * How sure the match is: Jev's chance, a barcode, or with the AI check
     * on, a name match Jev has not answered yet.
     *
     * @param  SuggestionRow  $row
     * @return array{label: string, tone: 'sure'|'likely'|'unchecked'}|null
     */
    private static function match(array $row, bool $aiChecked): ?array
    {
        return match (true) {
            $row['barcode'] => ['label' => __('Barcode match'), 'tone' => 'sure'],
            $row['chance'] !== null => [
                'label' => __(':percent% match', ['percent' => (int) round($row['chance'] * 100)]),
                'tone' => $row['chance'] >= self::SURE_FROM ? 'sure' : 'likely',
            ],
            $aiChecked => ['label' => __('Name match'), 'tone' => 'unchecked'],
            default => null,
        };
    }
}
