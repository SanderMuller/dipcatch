<?php declare(strict_types=1);

namespace App\Actions\Products;

/**
 * Why {@see SetAlertTarget} stored nothing. Each caller words it for its own
 * reader: an assistant is told which argument to change, a person what to do.
 */
enum AlertTargetRefusal
{
    /** No shop states a pack size, so the product has no price per unit. */
    case NoUnit;

    /** The product compares in another unit than the caller showed. */
    case UnitChanged;

    /** The shop is sold out, no longer tracked, not on this product, or not a price a shopper pays. */
    case ShopNotBuyable;

    /** A percentage with no best value and no shop to take it off. */
    case PercentageNeedsShop;

    /** A pack price with no best value and no shop whose pack it is for. */
    case PackPriceNeedsShop;

    /** The percentage takes the target to nothing. */
    case PercentageTooHigh;

    /** The pack price comes to nothing per unit. */
    case PackPriceTooLow;
}
