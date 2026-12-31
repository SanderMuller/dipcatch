<?php declare(strict_types=1);

namespace App\Http\Web\Data;

/**
 * The list menu in the header. `items` are the first few open ones only.
 */
final readonly class ShoppingMenu
{
    /**
     * @param  list<string>  $crossedIds
     * @param  list<ListMenuItem>  $items
     */
    public function __construct(
        public int $listedCount,
        public int $openCount,
        public array $crossedIds,
        public array $items,
    ) {}
}
