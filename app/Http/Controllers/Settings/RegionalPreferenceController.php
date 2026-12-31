<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateRegionalPreferencesRequest;
use App\Http\Web\Toast;
use App\Support\IanaTimezones;
use Illuminate\Http\RedirectResponse;

/**
 * The timezone the daily email follows, the country shops are suggested
 * for, and the currency new products start in.
 */
final class RegionalPreferenceController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(UpdateRegionalPreferencesRequest $request): RedirectResponse
    {
        $input = $request->safe();
        $timezone = $input->string('timezone')->toString();

        $this->user($request)->forceFill([
            'default_currency' => $input->string('default_currency')->toString(),
            'country' => $input->string('country')->toString(),
            'timezone' => IanaTimezones::isValid($timezone) ? $timezone : 'Europe/Amsterdam',
            // An explicit save is the strongest signal of intent, so stamp it:
            // the browser-detected timezone POST must never overwrite a choice
            // the user made deliberately.
            'timezone_detected_at' => now(),
        ])->save();

        Toast::success(__('Saved.'));

        return back();
    }
}
