<?php declare(strict_types=1);

namespace App\Http\Controllers\Extension;

use App\Actions\Tracking\ConfirmNewProduct;
use App\Billing\PlanLimitReached;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Extension\ExtensionPresenter;
use App\Http\Requests\Extension\StoreProductRequest;
use App\Models\User;
use App\Support\Drafts\DraftFailure;
use Illuminate\Http\JsonResponse;

final class ProductController extends Controller
{
    public function store(StoreProductRequest $request, ConfirmNewProduct $confirm): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $product = $confirm($user, $request->draft(), $request->title());
        } catch (PlanLimitReached $e) {
            throw ExtensionError::of(ExtensionErrorCode::PlanLimit, $e->getMessage());
        }

        if ($product instanceof DraftFailure) {
            throw ExtensionError::fromDraft($product);
        }

        return response()->json(['product' => ExtensionPresenter::product($product)], 201);
    }
}
