<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Shops\ProbeOutcome;
use App\Actions\Shops\ShopDraft;
use App\Actions\Suggestions\SuggestShops;
use App\Actions\Tracking\PreviewNewProduct;
use App\Actions\Tracking\PreviewShopForProduct;
use App\Actions\Tracking\ShopPreview;
use App\Enums\ProbeFailure;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ProbeShopRequest;
use App\Http\Web\ProbeErrorPresenter;
use App\Http\Web\ProbePresenter;
use App\Http\Web\ShopComparisonPresenter;
use App\Jobs\PrewarmShopSearches;
use App\Models\CatalogueLink;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebShopFinding;
use App\Services\ShopDiscovery\WebShopDiscovery;
use App\Services\Suggestions\ShopSuggestion;
use App\Support\DashboardSuggestions;
use App\Support\Drafts\LinkToken;
use App\Support\UrlNormalizer;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Http\JsonResponse;

/**
 * Reads a shop's page and says what it would be saved as. Nothing is stored:
 * the preview comes with a draft token, and saving takes that token.
 */
final class ShopProbeController extends Controller
{
    use ReadsOwnAccount;

    public function __construct(
        private readonly PreviewNewProduct $previewNewProduct,
        private readonly PreviewShopForProduct $previewShop,
        private readonly WebShopDiscovery $discovery,
        private readonly SuggestShops $suggest,
    ) {}

    public function __invoke(ProbeShopRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $productId = $request->safe()->nullableString('product_id');

        return response()->json($productId === null
            ? $this->forNewProduct($request, $user)
            : $this->forProduct($request, $user, $this->ownProduct($request, $productId)));
    }

    /**
     * @return array<string, mixed>
     */
    private function forNewProduct(ProbeShopRequest $request, User $user): array
    {
        $input = $request->safe();
        $variantKey = $input->nullableString('variant_key');
        $preview = ($this->previewNewProduct)(
            $user,
            $input->string('url')->toString(),
            $variantKey,
            selectors: $request->selectors(),
            manualCurrency: $request->selectors() === [] ? null : $input->nullableString('currency'),
        );

        if ($preview->draft === null) {
            return $this->notRead($preview->outcome, $variantKey);
        }

        $draft = self::draft($preview->outcome, (array) $preview->snapshot, $variantKey);
        $existing = $this->productOnPage($user, $draft->url);

        // The person is likely to save this, so its web search starts now.
        if (! $existing instanceof Product) {
            PrewarmShopSearches::dispatchFor($user, (string) $draft->title, $draft->currency);
        }

        return self::read($preview->draft, $preview->outcome, [
            ...ProbePresenter::page($preview->outcome, $draft),
            'comparison' => null,
            'existingProduct' => $existing instanceof Product ? ['id' => $existing->id, 'title' => $existing->title] : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function forProduct(ProbeShopRequest $request, User $user, Product $product): array
    {
        $input = $request->safe();
        $finding = $this->suggested($product, $input->nullableInteger('finding_id'));
        // The address comes from the finding, so the browser's own is not used.
        // Its variant is the one its read picked, until the person picks another.
        $url = $finding instanceof WebShopFinding ? $finding->add_url ?? $finding->url : $input->string('url')->toString();
        $variantKey = $input->nullableString('variant_key') ?? $finding?->variant_key;
        $preview = ($this->previewShop)(
            $user,
            $product->load('shops'),
            $url,
            $variantKey,
            $request->selectors(),
            $request->selectors() === [] ? null : $input->nullableString('currency'),
            self::countsItems($product),
        );

        if ($preview->draft === null) {
            if ($preview->outcome->saysGone()) {
                $this->dropSuggestion($user, $product, $url, $finding);
            }

            return $this->notRead($preview->outcome, $variantKey, $user, $product, $url);
        }

        return self::read($preview->draft, $preview->outcome, $this->besideProduct($user, $product, $preview));
    }

    /**
     * @return array<string, mixed>
     */
    private function besideProduct(User $user, Product $product, ShopPreview $preview): array
    {
        $draft = self::draft($preview->outcome, (array) $preview->snapshot, $preview->variantKey, self::countsItems($product));

        return [
            ...ProbePresenter::page($preview->outcome, $draft),
            'comparison' => ShopComparisonPresenter::of($product, $draft, $preview, $user),
            'existingProduct' => null,
        ];
    }

    private static function countsItems(Product $product): bool
    {
        return $product->category?->department()->countsItems() === true;
    }

    /** The web suggestion the person picked, on this product only. */
    private function suggested(Product $product, ?int $findingId): ?WebShopFinding
    {
        return $findingId === null ? null : WebShopFinding::query()->where('product_id', $product->id)->find($findingId);
    }

    /**
     * A suggestion whose page is gone leads nowhere for anyone, so it goes
     * without being asked. The record of a dataset row counts for every
     * account, so the row is looked up by the address that was read: the
     * browser does not get to name it.
     */
    private function dropSuggestion(User $user, Product $product, string $url, ?WebShopFinding $finding): void
    {
        $finding?->markGone();

        $listed = $finding instanceof WebShopFinding ? null : array_find(
            ($this->suggest)($product, verify: false),
            static fn (ShopSuggestion $suggestion): bool => $suggestion->url === $url,
        );

        if ($listed instanceof ShopSuggestion) {
            CatalogueLink::record($listed->chain, $listed->externalId, alive: false);
        }

        DashboardSuggestions::forget($user);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private static function draft(ProbeOutcome $outcome, array $snapshot, ?string $variantKey, bool $countsItems = false): ShopDraft
    {
        return ShopDraft::fromSnapshot(
            snapshot: $snapshot,
            url: (string) $outcome->normalizedUrl,
            adapterKey: (string) $outcome->adapterKey,
            variantKey: $variantKey,
            countsItems: $countsItems,
        );
    }

    /**
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    private static function read(string $draft, ProbeOutcome $outcome, array $preview): array
    {
        return ['state' => 'preview', 'draft' => $draft, 'preview' => $preview, 'variants' => ProbePresenter::variants($outcome)];
    }

    /**
     * A question about the page, or the reason it could not be read.
     *
     * @return array<string, mixed>
     */
    private function notRead(ProbeOutcome $outcome, ?string $variantKey, ?User $user = null, ?Product $product = null, string $url = ''): array
    {
        if ($outcome->isAmbiguous()) {
            return ['state' => 'variant_chooser', 'variants' => ProbePresenter::variants($outcome), 'chosen' => $variantKey ?? $outcome->variants[0]->key ?? null];
        }

        if ($outcome->shouldOfferManualSelector()) {
            return ['state' => 'manual_selector', 'message' => ProbePresenter::selectorMessage($outcome->extractionReason)];
        }

        $keepable = $user instanceof User && $product instanceof Product && $outcome->errorCode?->isWorthKeepingAsLink() === true;

        return ['state' => 'error', 'error' => ProbeErrorPresenter::of(
            $outcome,
            lookingUpLeads: $product instanceof Product && $this->looksUpLeads($outcome, $product),
            linkToken: $keepable ? LinkToken::issue($user, $product, $url, $outcome->errorCode) : null,
        )];
    }

    /**
     * A pasted Klarna page on a product web discovery runs for: its shops are
     * looked up, and the refusal says so.
     */
    private function looksUpLeads(ProbeOutcome $outcome, Product $product): bool
    {
        $klarnaUrl = $outcome->context['klarna_url'] ?? null;

        return $outcome->errorCode === ProbeFailure::NotAShop && is_string($klarnaUrl) && $this->discovery->useKlarnaPage($product, $klarnaUrl);
    }

    /** One of the account's products that is on this page already, whatever the variant. */
    private function productOnPage(User $user, string $url): ?Product
    {
        return Shop::query()
            ->where('url_hash', UrlNormalizer::hash($url))
            ->whereHas('product', static fn (EloquentQueryBuilder $products) => $products->where('user_id', $user->id))
            ->with('product')
            ->first()
            ?->product;
    }
}
