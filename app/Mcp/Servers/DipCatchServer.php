<?php declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddShopTool;
use App\Mcp\Tools\AddToShoppingListTool;
use App\Mcp\Tools\CreateProductTool;
use App\Mcp\Tools\DeleteProductTool;
use App\Mcp\Tools\GetProductTool;
use App\Mcp\Tools\ListCategoriesTool;
use App\Mcp\Tools\ListProductsTool;
use App\Mcp\Tools\PriceHistoryTool;
use App\Mcp\Tools\RecheckTool;
use App\Mcp\Tools\RemoveFromShoppingListTool;
use App\Mcp\Tools\RemoveShopTool;
use App\Mcp\Tools\SetCategoryTool;
use App\Mcp\Tools\SetImageTool;
use App\Mcp\Tools\SetPackSizeTool;
use App\Mcp\Tools\SetThresholdTool;
use App\Mcp\Tools\SetTitleTool;
use App\Mcp\Tools\ShoppingListTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('DipCatch')]
/*
 * Move this whenever a tool is added, removed, or changes its schema.
 *
 * The package declares `tools.listChanged: false`, which tells a client the
 * roster never changes and licenses it to cache the list and the schemas for
 * the life of the connection. A stateless HTTP server has no channel to push a
 * change notification on, so the advertised version is the only signal a client
 * gets that its cached copy is stale. Two tools were added without moving it,
 * and a live session kept seeing the nine that came before them.
 */
#[Version('1.17.0')]
#[Instructions(<<<'TEXT'
DipCatch tracks the price of things this user buys more than once, at the
shops they choose, and tells them when one drops.

A product is one thing the user buys. It holds one or more shops, each a URL at
a different retailer selling that same thing. DipCatch re-checks each shop and
answers two questions about it: lowest price, the smallest amount of money at
the till, and best value, the lowest price per kilo, litre or piece. They are
often different shops, and a drop alert fires on best value.

A shop belongs on a product when its page sells the same product. Its price
today does not matter for that: tracking is for catching a later drop, so a
shop that is expensive now is still useful.

A stored price or stock value is as old as its last check. Rechecks run on a
schedule, and the recheck tool reads the shop pages again right away.

Adding a product or a shop takes two calls. The first call to create_product or
add_shop, without `confirm`, fetches the page, returns what it found (title,
price, shop, pack size) and stores nothing. A page can be read wrong, so this
is where the user checks the result. The second call, with `confirm: true` and
the `draft` token from the first, stores it once the user agrees. It does not
fetch the page again. The exception is add_shop with `keep_as_link: true`, which
saves a link to a page DipCatch cannot read in a single call.

Every tool acts on this user's own data and takes no user id. Every plan has a
product limit. When it is reached the tool says so and writes nothing, and a
retry gives the same answer until there is room.

The shopping list holds tracked products the user means to buy, each under the
shop where it is the best buy now. add_to_shopping_list takes several products
in one call, with ids from list_products. A product that is not tracked yet
needs create_product first.
TEXT)]
final class DipCatchServer extends Server
{
    /**
     * The package pages tools/list at 15. Past that, a client that does not
     * follow `nextCursor` never sees the rest of the roster, so every tool
     * goes out in the first page.
     */
    public int $defaultPaginationLength = 50;

    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListProductsTool::class,
        ListCategoriesTool::class,
        GetProductTool::class,
        CreateProductTool::class,
        AddShopTool::class,
        RecheckTool::class,
        RemoveShopTool::class,
        SetThresholdTool::class,
        SetPackSizeTool::class,
        SetTitleTool::class,
        SetCategoryTool::class,
        SetImageTool::class,
        PriceHistoryTool::class,
        DeleteProductTool::class,
        ShoppingListTool::class,
        AddToShoppingListTool::class,
        RemoveFromShoppingListTool::class,
    ];
}
