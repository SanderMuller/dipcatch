<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\RendersSettings;
use Inertia\Response;

/** Light or dark. The browser keeps the choice; see `resources/js/lib/appearance.ts`. */
final class AppearanceController extends Controller
{
    use RendersSettings;

    public function __invoke(): Response
    {
        return $this->settingsPage('appearance', __('Appearance settings'));
    }
}
