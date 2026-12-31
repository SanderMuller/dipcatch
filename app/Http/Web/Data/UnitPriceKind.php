<?php declare(strict_types=1);

namespace App\Http\Web\Data;

enum UnitPriceKind: string
{
    case Note = 'note';
    case Warning = 'warning';
    case Figure = 'figure';
}
