<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Products\SuggestAlert;
use App\Enums\DepthSource;
use App\Enums\PromotionDepthBand;
use App\Models\Product;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\AlertSuggestion\AlertSuggestion;
use App\Support\AlertSuggestion\NormalPrice;
use App\Support\MoneyFormatter;
use App\Support\ShopNames;
use App\Support\UnitWord;

/**
 * The suggested alert, as a choice among the prices in the alert form.
 *
 * `checking` means the AI still has to say how deep the promotions of this
 * product go: the page then asks once, at `app.products.alert-suggestion`, and
 * shows no numbers that could still change. `fingerprint` stands for the
 * product as it was, so the page can tell whether an answer still fits.
 *
 * @phpstan-type SuggestionProps array{checking: bool, fingerprint: ?string, unitTarget: ?string, sealed: ?string, depth: int, promotion: ?string, insight: ?string, detail: string, reason: string}
 */
final readonly class AlertSuggestionPresenter
{
    public function __construct(private SuggestAlert $suggest) {}

    /**
     * @param  PromotionDepthBand|null  $answer  What the AI just said, also when it could not say.
     * @return SuggestionProps
     */
    public function of(Product $product, User $user, ?PromotionDepthBand $answer = null): array
    {
        $asksAi = $user->wantsShopChecks() && TypeSafeClient::configured();
        $band = $asksAi ? $answer ?? $this->suggest->remembered($product) : PromotionDepthBand::Unknown;
        $suggestion = AlertSuggestion::for($product, $band ?? PromotionDepthBand::Unknown);

        return [
            'checking' => $band === null,
            'fingerprint' => $asksAi ? $this->suggest->fingerprint($product) : null,
            'unitTarget' => $suggestion->unitTarget,
            'sealed' => $suggestion->unitTarget === null ? null : AlertFormState::sealSuggestion($user, $product, $suggestion->unitTarget),
            'depth' => $suggestion->depth,
            'promotion' => self::promotion($suggestion),
            'insight' => self::insight($suggestion),
            'detail' => self::detail($product, $suggestion),
            'reason' => self::reasonForNone($product, $suggestion),
        ];
    }

    private static function promotion(AlertSuggestion $suggestion): ?string
    {
        if ($suggestion->promotionNowHost === null) {
            return null;
        }

        return __(':shop has this :depth% off now.', [
            'shop' => ShopNames::label($suggestion->promotionNowHost),
            'depth' => $suggestion->promotionNowDepth,
        ]);
    }

    /** Why the suggestion is the price it is. */
    private static function insight(AlertSuggestion $suggestion): ?string
    {
        $depth = ['depth' => $suggestion->depth];

        if ($suggestion->cappedByLaw) {
            return __('Alcohol can go at most :depth% off in the Netherlands.', $depth);
        }

        if ($suggestion->halfwayToOffer) {
            return __('We suggest a price halfway between that and its usual offers.');
        }

        if ($suggestion->depthSource === DepthSource::Jev) {
            return __('Products like this often go :depth% off.', $depth);
        }

        if ($suggestion->depthSource !== DepthSource::Category || $suggestion->category === null) {
            return null;
        }

        return __(':category often goes about :depth% off.', ['category' => $suggestion->category->label(), ...$depth]);
    }

    /** The rest, for once it is the chosen alert, so the list stays short. */
    private static function detail(Product $product, AlertSuggestion $suggestion): string
    {
        $sentences = [];

        if ($suggestion->normalUnitPrice !== null) {
            $sentences[] = __('The normal price is :normal.', ['normal' => self::perUnit($product, $suggestion->unit, $suggestion->normalUnitPrice)]);
        }

        if ($suggestion->cheapOutliers !== []) {
            $sentences[] = trans_choice(
                ':shops is normally far cheaper than the other shops, so its price does not count as the normal one.|:shops are normally far cheaper than the other shops, so their prices do not count as the normal one.',
                count($suggestion->cheapOutliers),
                ['shops' => implode(', ', array_map(ShopNames::label(...), $suggestion->cheapOutliers))],
            );
        }

        if ($suggestion->alreadyMet) {
            $sentences[] = __('It is at that price now, so we notify you from the next time it gets there.');
        }

        return implode(' ', $sentences);
    }

    /** Per item where the product page reads so. */
    private static function perUnit(Product $product, ?string $unit, string $amount): string
    {
        $packs = $product->comparablePacks();
        $items = $packs->leadingItems();

        return $items !== null && $unit === $packs->unit()
            ? MoneyFormatter::each($items->fromUnitPrice($amount), $product->currency)
            : MoneyFormatter::unitPrice($amount, $product->currency) . ' ' . UnitWord::labelFor($unit);
    }

    /** What the wizard says where there is no target to suggest. */
    private static function reasonForNone(Product $product, AlertSuggestion $suggestion): string
    {
        $reason = match (true) {
            $suggestion->band === PromotionDepthBand::Fixed => __('This product has a fixed price, so we suggest no target: we tell you when the price drops well under its usual price.'),
            $suggestion->unit === null => __('We could not read a pack size, so we suggest no target: we tell you when the price drops well under its usual price.'),
            $suggestion->normalUnitPrice === null => __('We could not tell its normal price, so we suggest no target: we tell you when the price drops well under its usual price.'),
            default => __('We have no sign that this product goes on sale, so we suggest no target: we tell you when the price drops well under its usual price.'),
        };

        return $product->shops->contains(NormalPrice::isOnOffer(...))
            ? $reason . ' ' . __('It is on offer now, so for its first weeks that counts from the offer price.')
            : $reason;
    }
}
