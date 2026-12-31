<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class Bell
{
    /**
     * @param  list<AlertItem>  $items
     */
    public function __construct(
        public int $unreadCount,
        public array $items,
    ) {}
}
