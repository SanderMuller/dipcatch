<?php declare(strict_types=1);

namespace App\Http\Controllers\Extension;

use App\Actions\Tracking\ConfirmShop;
use App\Actions\Tracking\DuplicateShop;
use App\Actions\Tracking\PreviewShopForProduct;
use App\Billing\PlanLimitReached;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Extension\ExtensionPresenter;
use App\Http\Requests\Extension\PreviewPageRequest;
use App\Http\Requests\Extension\StoreShopRequest;
use App\Models\Product;
use App\Models\User;
use App\Support\Drafts\DraftFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class ShopController extends Controller
{
    public function preview(PreviewPageRequest $request, string $product, PreviewShopForProduct $previewShop): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $owned = $this->ownedProduct($request, $product);

        $preview = $previewShop($user, $owned->load('shops'), $request->url(), $request->variantKey());

        if (! $preview->isSuccess()) {
            throw ExtensionError::fromProbe($preview->outcome);
        }

        return response()->json([
            'page' => ExtensionPresenter::page((array) $preview->snapshot, $preview->outcome, $preview->variantKey),
            'product' => ExtensionPresenter::product($owned),
            'notes' => ExtensionPresenter::shopNotes($preview),
            'draft' => $preview->draft,
        ]);
    }

    public function store(StoreShopRequest $request, string $product, ConfirmShop $confirm): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $owned = $this->ownedProduct($request, $product);

        try {
            $shop = $request->keepsAsLink()
                ? $confirm->keepAsLink($owned, $request->url())
                : $confirm($user, $owned, $request->draft());
        } catch (InvalidArgumentException) {
            throw ExtensionError::of(ExtensionErrorCode::InvalidUrl);
        } catch (DuplicateShop) {
            throw ExtensionError::of(ExtensionErrorCode::Duplicate);
        } catch (PlanLimitReached $e) {
            throw ExtensionError::of(ExtensionErrorCode::PlanLimit, $e->getMessage());
        }

        if ($shop instanceof DraftFailure) {
            throw ExtensionError::fromDraft($shop);
        }

        return response()->json(['product' => ExtensionPresenter::product($owned->refresh())], 201);
    }

    /**
     * A foreign or unknown id answers exactly as one that never existed.
     */
    private function ownedProduct(Request $request, string $id): Product
    {
        /** @var User $user */
        $user = $request->user();

        $product = $user->products()->whereKey($id)->first();

        if (! $product instanceof Product) {
            throw ExtensionError::of(ExtensionErrorCode::NotFound);
        }

        return $product;
    }
}
