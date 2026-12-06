<?php declare(strict_types=1);

namespace App\Http\Controllers\Extension;

use App\Actions\Shops\ShopDraft;
use App\Actions\Tracking\FindOwnProductMatches;
use App\Actions\Tracking\MatchKind;
use App\Actions\Tracking\PreviewNewProduct;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Extension\ExtensionPresenter;
use App\Http\Requests\Extension\PreviewPageRequest;
use App\Models\Shop;
use App\Models\User;
use App\Support\UrlNormalizer;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use SanderMuller\FluentValidation\FluentRule;

/**
 * The page the user is on: is it tracked, and what would tracking it do.
 */
final class PageController extends Controller
{
    /**
     * The user's tracked pages on one host, for the toolbar badge.
     *
     * Only the host arrives here, never the page: the extension compares the
     * paths itself. Nothing about the request is stored.
     */
    public function tracked(Request $request): JsonResponse
    {
        /** @var array{host: string} $data */
        $data = $request->validate([
            'host' => FluentRule::string()->required()->max(253),
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $host = UrlNormalizer::normalizeHost($data['host']);
        } catch (InvalidArgumentException) {
            return response()->json(['pages' => []]);
        }

        $shops = Shop::query()
            ->with('product:id,title')
            ->where('host', $host)
            ->whereHas('product', fn (EloquentQueryBuilder $products): EloquentQueryBuilder => $products->where('user_id', $user->getKey()))
            ->get(['id', 'product_id', 'url', 'variant_key']);

        return response()->json([
            'pages' => $shops->map(static fn (Shop $shop): array => [
                'product_id' => (string) $shop->product_id,
                'product_title' => $shop->product?->title,
                'path' => (string) parse_url($shop->url, PHP_URL_PATH),
                'query' => (string) parse_url($shop->url, PHP_URL_QUERY),
                'variant_key' => $shop->variant_key,
            ]),
        ]);
    }

    /**
     * Read the page and say whether it is tracked, belongs to a product the
     * user has, or is new. The draft creates a new product; adding the page
     * to a chosen product reads it again for that product.
     */
    public function preview(PreviewPageRequest $request, FindOwnProductMatches $matches, PreviewNewProduct $previewNewProduct): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $variantKey = $request->variantKey();

        // Before anything is fetched: the address alone may already say it.
        $tracked = $matches->trackedShops($user, $request->url(), $variantKey, anyVariant: $variantKey === null);

        if ($tracked !== []) {
            return response()->json([
                'page' => null,
                'match' => ExtensionPresenter::match(FindOwnProductMatches::tracked($tracked)),
                'draft' => null,
            ]);
        }

        $preview = $previewNewProduct($user, $request->url(), $variantKey);

        if (! $preview->isSuccess()) {
            throw ExtensionError::fromProbe($preview->outcome);
        }

        $snapshot = (array) $preview->snapshot;
        $match = $matches($user, ShopDraft::fromSnapshot(
            $snapshot,
            (string) $preview->outcome->normalizedUrl,
            (string) $preview->outcome->adapterKey,
            variantKey: $variantKey,
        ));

        return response()->json([
            'page' => ExtensionPresenter::page($snapshot, $preview->outcome, $variantKey),
            'match' => ExtensionPresenter::match($match),
            'draft' => $match->kind === MatchKind::Tracked ? null : $preview->draft,
        ]);
    }
}
