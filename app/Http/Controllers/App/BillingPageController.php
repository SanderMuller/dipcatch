<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\BillingPageRequest;
use App\Http\Web\BillingPresenter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Plan & billing. After a checkout the page asks for its props again until
 * Stripe's webhook made the account Pro.
 */
final class BillingPageController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(BillingPageRequest $request): Response
    {
        return Inertia::render('billing', [
            'title' => __('Plan & billing'),
            'billing' => fn (): array => BillingPresenter::of($this->user($request)),
            'checkoutDone' => $request->checkoutDone(),
        ]);
    }
}
