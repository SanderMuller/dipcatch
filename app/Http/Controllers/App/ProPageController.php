<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\ProPitch;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Web\PlanComparisonPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where every Pro hint in the app leads: what Pro adds, then one button to
 * checkout. An account that already has Pro, or one checkout would refuse,
 * goes to the billing page instead.
 */
final class ProPageController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);

        if ($user->isPro() || $user->billing_blocked_at !== null || $user->hasRunningSubscription()) {
            return redirect()->route('app.billing');
        }

        $pro = Entitlements::of(Plan::Pro);

        return Inertia::render('pro', [
            'title' => __('Pro'),
            'freeShops' => Entitlements::of(Plan::Free)->maxShopsPerProduct(),
            'pro' => [
                'products' => $pro->maxProducts(),
                'recheckHours' => $pro->recheckIntervalHours(),
                'historyDays' => $pro->historyKeptDays(),
            ],
            'comparison' => PlanComparisonPresenter::of(ProPitch::for($user)?->offersTrial === true),
        ]);
    }
}
