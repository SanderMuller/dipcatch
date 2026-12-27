<?php declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Enums\ExtensionErrorCode;
use App\Http\Extension\ExtensionError;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;

/** For the extension's and the app's API. */
trait FindsOwnProduct
{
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
