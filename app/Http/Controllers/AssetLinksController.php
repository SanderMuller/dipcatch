<?php declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Config;

/**
 * Tells Android that the DipCatch app may open this website's links. Google
 * signs the app again for Google Play, so a phone can hold either certificate.
 *
 * @see https://developer.android.com/training/app-links/configure-assetlinks
 */
final class AssetLinksController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $packageName = Config::string('android.package_name');
        $fingerprints = Config::array('android.certificate_fingerprints');

        if ($packageName === '' || $fingerprints === []) {
            return response()->json([], 404);
        }

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $packageName,
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]]);
    }
}
