<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Products\SearchProductsByName;
use App\Actions\Products\SearchProductsOnTheWeb;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\NameSearchRequest;
use App\Http\Requests\App\WebNameSearchRequest;
use App\Http\Web\NameSearchPresenter;
use App\Http\Web\NameSearchTicket;
use App\Services\ProductSearch\NameSearchResult;
use App\Services\ProductSearch\WebNameSearchStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * The wizard's one input, for a shop link or a product name. A link is only
 * recognised here: the page then checks it as a link. A name searches the
 * catalogue and bol.com, and the web on request. See
 * `specs/product-name-search.md`, sections 2 to 5.
 */
final class NameSearchController extends Controller
{
    use ReadsOwnAccount;

    public function __construct(private readonly SearchProductsOnTheWeb $web) {}

    public function store(NameSearchRequest $request, SearchProductsByName $search): JsonResponse
    {
        $user = $this->user($request);
        $link = $request->link();

        if ($link !== null) {
            return response()->json(['link' => $link]);
        }

        $text = $request->typed();
        // One string for the catalogue, bol.com, the gate and the web search.
        $results = $search($user, SearchProductsOnTheWeb::searchTextOf($text));

        if ($results->throttled) {
            throw ValidationException::withMessages(['query' => __('Too many searches. Wait a minute and try again.')]);
        }

        $ticket = new NameSearchTicket(
            text: $text,
            titles: array_map(static fn (NameSearchResult $result): string => $result->title, $results->items),
            hasFullMatch: $results->fullMatch,
            isStored: $this->web->isStored($text),
            isCapSpent: $this->web->capSpent($user),
        );

        return response()->json([
            'link' => null,
            'text' => $text,
            'rows' => NameSearchPresenter::rows($results->items),
            'bolFailed' => $results->bolFailed,
            'announcement' => trans_choice('{0} Nothing found for this name.|{1} One product found.|[2,*] :count products found.', count($results->items)),
            'web' => [
                // Switched off app-wide, only a stored search can still show.
                'offered' => $this->web->enabled() || $ticket->isStored,
                'block' => $ticket->block(),
                'ticket' => $ticket->seal($user),
            ],
        ]);
    }

    public function web(WebNameSearchRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $ticket = NameSearchTicket::open($user, $request->ticket());

        if ($ticket === null) {
            throw ValidationException::withMessages(['ticket' => __('Look up the product again, then search the web for it.')]);
        }

        $outcome = ($this->web)($user, $ticket->text, $ticket->results(), $ticket->verdict);
        $isFound = $outcome->status === WebNameSearchStatus::Found;
        $next = $ticket->after($outcome);
        $note = $outcome->status->note();

        return response()->json([
            'found' => $isFound,
            'rows' => NameSearchPresenter::rows($outcome->items),
            'note' => $note,
            'block' => $next->block(),
            'ticket' => $next->seal($user),
            'announcement' => $isFound
                ? trans_choice('{0} The web search found no shops for this name.|{1} The web search found one result.|[2,*] The web search found :count results.', count($outcome->items))
                : (string) ($note ?? $next->block()),
        ]);
    }
}
