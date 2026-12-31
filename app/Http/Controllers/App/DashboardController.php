<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Billing\PlanLimits;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Web\DashboardPresenter;
use App\Http\Web\SuggestedShopsPresenter;
use App\Http\Web\TrackingIdeasPresenter;
use App\Http\Web\UncategorisedProductsPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(Request $request, PlanLimits $limits, SuggestedShopsPresenter $suggestedShops): Response
    {
        $user = $this->user($request);

        return Inertia::render('dashboard', [
            'title' => __('Dashboard'),
            'canAddProduct' => static fn (): bool => $limits->canAddProduct($user),
            'overview' => static fn (): array => DashboardPresenter::of($user),
            'trackingIdeas' => static fn (): array => TrackingIdeasPresenter::of($user),
            'uncategorised' => static fn (): ?array => UncategorisedProductsPresenter::of($user),
            // Matching the daily dataset takes longer than the rest of the page.
            'suggestedShops' => Inertia::defer(static fn (): array => $suggestedShops->for($user)),
        ]);
    }
}
