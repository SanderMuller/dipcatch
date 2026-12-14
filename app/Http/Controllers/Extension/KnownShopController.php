<?php declare(strict_types=1);

namespace App\Http\Controllers\Extension;

use App\Http\Controllers\Controller;
use App\Support\SupportedShops;
use Illuminate\Http\JsonResponse;

/**
 * The shops DipCatch reads, with a path pattern for those whose product pages
 * carry no structured data. The list is the same for every user, so asking
 * for it says nothing about what the user browses.
 */
final class KnownShopController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'hosts' => SupportedShops::hostsWithReader(),
            'product_paths' => (object) SupportedShops::productPathPatterns(),
        ]);
    }
}
