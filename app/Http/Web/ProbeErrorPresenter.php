<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Shops\ProbeOutcome;
use App\Enums\ProbeFailure;
use App\Support\MoneyFormatter;
use App\Support\ShopNames;

/**
 * Why a page could not be checked, in the words the person reads.
 * `resources/js/types/add-shop.ts` has the shape (`ProbeError`).
 */
final class ProbeErrorPresenter
{
    /**
     * @return array{code: string, message: string, gone: bool, offersRequest: bool, leads: list<array{shop: string, price: string, title: string}>, lookingUpLeads: bool, linkToken: ?string}
     */
    public static function of(ProbeOutcome $outcome, bool $lookingUpLeads = false, ?string $linkToken = null): array
    {
        $code = $outcome->isDuplicate() ? 'duplicate' : $outcome->errorCode->value ?? ProbeFailure::ExtractionFailed->value;

        return [
            'code' => $code,
            'message' => self::message($outcome),
            'gone' => $outcome->saysGone(),
            'offersRequest' => $outcome->errorCode === ProbeFailure::ExtractionFailed && $outcome->extractionReason !== 'amazon_no_featured_offer',
            'leads' => self::leads($outcome),
            'lookingUpLeads' => $lookingUpLeads,
            'linkToken' => $linkToken,
        ];
    }

    private static function message(ProbeOutcome $outcome): string
    {
        if ($outcome->isDuplicate()) {
            $host = $outcome->existingShop?->host;

            return 'This URL is already tracked for this product' . ($host === null ? '' : ' (' . ShopNames::label($host) . ')') . '.';
        }

        return match ($outcome->errorCode) {
            ProbeFailure::InvalidUrl => 'That does not look like a product link.',
            ProbeFailure::RobotsDisallowed => 'This shop\'s robots.txt forbids automated access.',
            ProbeFailure::Blocked => self::persists($outcome)
                ? 'This shop has blocked our last ' . self::fact($outcome, 'failures', '0') . ' requests. Trying again won\'t help.'
                : 'This shop is blocking automated checks (Cloudflare/Akamai). We can\'t track it right now.',
            ProbeFailure::HostRateLimited => 'This shop returned a rate-limit response (HTTP 429). ' . self::retry($outcome),
            ProbeFailure::LocalThrottle => 'We\'re spacing out checks to this shop to be polite. ' . self::retry($outcome),
            ProbeFailure::ProbeRateLimited => 'You have checked too many links in the last minute. ' . self::retry($outcome),
            ProbeFailure::TemporaryFailure => self::persists($outcome)
                ? 'This shop hasn\'t answered our last ' . self::fact($outcome, 'failures', '0') . ' requests. Trying again now won\'t help.'
                : 'The shop is having a server problem (HTTP ' . self::fact($outcome, 'status', '5xx') . '). Try again later.',
            ProbeFailure::HttpError => $outcome->saysGone()
                ? 'The shop no longer has this page. It may have stopped selling the product, or moved it to another link.'
                : 'The shop answered with an error. Check the link and try again.',
            ProbeFailure::CurrencyMismatch => 'That shop sells in ' . self::fact($outcome, 'actual', '?') . ' but this product is tracked in ' . self::fact($outcome, 'expected', '?') . '. Multi-currency tracking is not supported yet.',
            ProbeFailure::ShopNotServable => 'This shop builds its prices in the browser, so there is nothing for DipCatch to read on the page. It cannot be tracked.',
            ProbeFailure::NotAShop => 'This is a comparison site, not a shop. Paste the link of the shop that sells it.',
            ProbeFailure::NotListedOnline => self::fact($outcome, 'shop', 'This shop') . ' does not list this product on its website, so there is no price to read. Search the shop\'s own site for it, or add another shop.',
            ProbeFailure::NotInDataset => self::notInDataset($outcome),
            ProbeFailure::ExtractionFailed, null => $outcome->extractionReason === 'amazon_no_featured_offer'
                ? 'Amazon has no main offer for this product right now. The page only shows "See All Buying Options", or Amazon does not ship this product to the address it assumes for DipCatch. There is no price on the page to read, so try again later.'
                : 'DipCatch could not read a price from that page. Most shops work from the product URL itself.',
        };
    }

    private static function notInDataset(ProbeOutcome $outcome): string
    {
        return match ($outcome->context['reason'] ?? null) {
            'unrecognized_url' => 'No product id found in that URL. Paste a product page URL for this shop (not a category or search page).',
            'dataset_empty' => 'The daily price dataset has not been loaded yet. Run php artisan dipcatch:refresh-checkjebon once.',
            default => 'This product is not in the daily price dataset (checkjebon.nl). DipCatch can only track dataset-listed products for this shop.',
        };
    }

    private static function retry(ProbeOutcome $outcome): string
    {
        return 'Try again in ' . self::fact($outcome, 'retry_after_seconds', '~60') . ' seconds.';
    }

    private static function persists(ProbeOutcome $outcome): bool
    {
        return ($outcome->context['persistent'] ?? false) === true;
    }

    private static function fact(ProbeOutcome $outcome, string $key, string $otherwise): string
    {
        $value = $outcome->context[$key] ?? null;

        return is_scalar($value) ? (string) $value : $otherwise;
    }

    /**
     * The shops a pasted Klarna page lists. Without links: Klarna's are paid
     * click redirects that DipCatch never follows.
     *
     * @return list<array{shop: string, price: string, title: string}>
     */
    private static function leads(ProbeOutcome $outcome): array
    {
        $leads = $outcome->context['leads'] ?? null;
        $shown = [];

        foreach (is_array($leads) ? $leads : [] as $lead) {
            if (is_array($lead) && is_string($lead['shop'] ?? null) && is_string($lead['price'] ?? null) && is_string($lead['currency'] ?? null) && is_string($lead['title'] ?? null)) {
                $shown[] = ['shop' => $lead['shop'], 'price' => MoneyFormatter::format($lead['price'], $lead['currency']), 'title' => $lead['title']];
            }
        }

        return $shown;
    }
}
