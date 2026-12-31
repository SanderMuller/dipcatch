<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\TrackingIdea;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\HideTrackingIdeasRequest;
use App\Http\Requests\App\MarkTrackingIdeaRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The getting-started checklist on the dashboard. An idea is ticked, marked
 * "not for me", or open again; the whole list can be hidden.
 */
final class TrackingIdeaController extends Controller
{
    use ReadsOwnAccount;

    public function update(MarkTrackingIdeaRequest $request, TrackingIdea $idea): RedirectResponse
    {
        $this->user($request)->trackingIdeaMarks()->updateOrCreate(
            ['idea' => $idea->value],
            ['state' => $request->safe()->string('state')->toString(), 'marked_at' => now()],
        );

        return back();
    }

    public function destroy(Request $request, TrackingIdea $idea): RedirectResponse
    {
        $this->user($request)->trackingIdeaMarks()->where('idea', $idea->value)->delete();

        return back();
    }

    public function hide(HideTrackingIdeasRequest $request): RedirectResponse
    {
        $this->user($request)->forceFill([
            'tracking_ideas_hidden_at' => $request->safe()->boolean('hidden') ? now() : null,
        ])->save();

        return back();
    }
}
