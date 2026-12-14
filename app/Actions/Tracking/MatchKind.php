<?php declare(strict_types=1);

namespace App\Actions\Tracking;

/**
 * How a page relates to the products a user already tracks.
 */
enum MatchKind: string
{
    /** The page is already a shop of one of the user's products. */
    case Tracked = 'tracked';

    /** One product is clearly the same: offer to add the page to it. */
    case Strong = 'strong';

    /** One or more products may be the same: let the user pick. */
    case Choose = 'choose';

    /** Nothing matches: offer a new product. */
    case None = 'none';
}
