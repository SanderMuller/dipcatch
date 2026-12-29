<?php declare(strict_types=1);

namespace App\Listeners;

use App\Models\Product;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;

/**
 * Signing in, registering and verifying an address return to the page that
 * was asked for before. When that page is a product of another account, or a
 * deleted one, the first thing a new account saw was "403 This action is
 * unauthorized". Forgetting the page sends them to the dashboard instead.
 */
final class ForgetIntendedProductOfAnotherAccount
{
    /** A product's page and everything under it. */
    private const string PRODUCT_PATH = '#^/app/products/([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})(?![0-9a-f-])#i';

    public function handle(Login|Verified $event): void
    {
        $intended = session('url.intended');

        if (! is_string($intended) || preg_match(self::PRODUCT_PATH, (string) parse_url($intended, PHP_URL_PATH), $match) !== 1) {
            return;
        }

        $product = Product::query()->find($match[1]);

        if ($product === null || $event->user->cannot('view', $product)) {
            session()->forget('url.intended');
        }
    }
}
