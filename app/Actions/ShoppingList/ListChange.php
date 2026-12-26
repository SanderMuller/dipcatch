<?php declare(strict_types=1);

namespace App\Actions\ShoppingList;

use Carbon\CarbonImmutable;

/**
 * One change the app made to the shopping list, maybe hours ago without a
 * connection. `listedAt` names the entry the user saw: null for an add.
 */
final readonly class ListChange
{
    public function __construct(
        public string $id,
        public string $productId,
        public ListChangeAction $action,
        public ?CarbonImmutable $listedAt = null,
    ) {}
}
