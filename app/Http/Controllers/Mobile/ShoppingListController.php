<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\ShoppingList\ApplyListChanges;
use App\Http\Controllers\Controller;
use App\Http\Mobile\MobileShoppingListPresenter;
use App\Http\Requests\Mobile\ListChangesRequest;
use App\Models\User;
use App\Support\ShoppingList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShoppingListController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(MobileShoppingListPresenter::present(ShoppingList::forUser($user)));
    }

    /** Answers the whole list, which replaces the one on the phone. */
    public function change(ListChangesRequest $request, ApplyListChanges $apply): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $skipped = $apply($user, $request->changes());

        return response()->json([
            ...MobileShoppingListPresenter::present(ShoppingList::forUser($user)),
            'skipped' => $skipped,
        ]);
    }
}
