<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

/**
 * Why a purchase is never acknowledged. Google refunds and revokes a purchase
 * nobody acknowledges within three days. Stored on the row.
 */
enum PlayRefusal: string
{
    case Blocked = 'blocked';
    case Comped = 'comped';
    case StripeActive = 'stripe_active';
    case PlayActive = 'play_active';

    public function message(): string
    {
        return match ($this) {
            self::Blocked => __('This account cannot buy Pro. Google Play refunds this purchase within 3 days.'),
            self::Comped, self::StripeActive, self::PlayActive => __('You already have Pro. Google Play refunds this purchase within 3 days.'),
        };
    }
}
