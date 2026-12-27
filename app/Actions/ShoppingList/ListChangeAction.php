<?php declare(strict_types=1);

namespace App\Actions\ShoppingList;

/**
 * What the app can do to the shopping list. States, not toggles, so a request
 * that arrives twice gives the same list. The values are part of the app's API.
 */
enum ListChangeAction: string
{
    case Add = 'add';
    case CrossOff = 'cross_off';
    case Uncross = 'uncross';
    case Remove = 'remove';
}
