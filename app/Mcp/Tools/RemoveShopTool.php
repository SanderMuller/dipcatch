<?php declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Shops\RemoveTrackedShop;
use App\Mcp\Concerns\InteractsWithOwner;
use App\Mcp\Support\ProductPresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('remove_shop')]
#[Title('Remove shop')]
#[Description('Removes one shop from a tracked product, with the price checks saved for that shop. The product and its other shops stay. Cannot be undone; confirm with the user first.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsOpenWorld(false)]
final class RemoveShopTool extends Tool
{
    use InteractsWithOwner;

    public function __construct(
        private readonly ProductPresenter $presenter,
        private readonly RemoveTrackedShop $removeShop,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate(['shop_id' => ['required', 'uuid']]);

        // Scoped through the product: a shop id says nothing about who owns it.
        $shop = $this->ownedShop($request, $this->str($validated, 'shop_id'));

        if ($shop === null) {
            return Response::error('No such shop.');
        }

        $product = $shop->product;

        if ($product === null) {
            return Response::error('No such shop.');
        }

        ($this->removeShop)($product, $shop);

        return Response::structured($this->presenter->detail($product));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'shop_id' => $schema->string()->format('uuid')->description('From get_product.')->required(),
        ];
    }
}
