<?php declare(strict_types=1);

namespace App\Http\Controllers\App\Concerns;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** For the pages and actions of the signed-in web app. */
trait ReadsOwnAccount
{
    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * One of this account's products. A value that is not a UUID answers 404
     * before any query: Postgres rejects it in a uuid comparison, which would
     * otherwise be a 500.
     */
    private function ownProduct(Request $request, string $id): Product
    {
        abort_unless(Str::isUuid($id), 404);

        $user = $this->user($request);

        // Known already, so its plan is not read a second time through the product.
        return $user->products()->findOrFail($id)->setRelation('user', $user);
    }

    /**
     * A shop of the product the page shows. Another account's shop answers
     * 404, and so does one of this account's own shops on another product,
     * which the page would otherwise edit or delete unseen.
     */
    private function ownShop(Product $product, string $id): Shop
    {
        abort_unless(Str::isUuid($id), 404);

        return $product->shops()->findOrFail($id);
    }
}
