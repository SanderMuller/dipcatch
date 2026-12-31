<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Analytics\Actions\UnlinkPageViews;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateUsageTrackingRequest;
use App\Http\Web\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * The objection (GDPR Art. 21) to linking page views to the account.
 * Switching it off also unlinks the views already stored.
 */
final class UsageTrackingController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(UpdateUsageTrackingRequest $request, UnlinkPageViews $unlinker): RedirectResponse
    {
        $user = $this->user($request);
        $allowed = $request->safe()->boolean('usage_tracking');

        $user->forceFill(['usage_tracking_opted_out' => ! $allowed])->saveOrFail();

        if (! $allowed) {
            $unlinker($user);
        }

        Toast::success(__('Saved.'));

        return back();
    }
}
