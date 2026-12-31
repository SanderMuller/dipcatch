<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Users\SwitchOnAiFeature;
use App\Enums\AiFeature;
use App\Enums\AiPromptPlace;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Web\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SanderMuller\FluentValidation\FluentRule;

/**
 * Switches on the AI features a Pro plan includes, from the one-time offer or
 * from a prompt beside the work a feature takes over. Nothing is switched on
 * without a click.
 */
final class AiFeatureController extends Controller
{
    use ReadsOwnAccount;

    /** The one-time offer opened, so it never opens again. */
    public function offerShown(Request $request): Response
    {
        $user = $this->user($request);

        if ($user->ai_offer_shown_at === null) {
            $user->forceFill(['ai_offer_shown_at' => now()])->save();
        }

        return response()->noContent();
    }

    public function acceptOffer(Request $request, SwitchOnAiFeature $switchOn): RedirectResponse
    {
        /** @var array{features?: list<string>} $data */
        $data = $request->validate([
            'features' => FluentRule::array()->max(count(AiFeature::cases()))->each(FluentRule::string()
                ->enum(AiFeature::class)),
        ]);

        $user = $this->user($request);
        $switched = 0;

        foreach (array_unique($data['features'] ?? []) as $value) {
            $feature = AiFeature::from($value);

            if (! $feature->isOn($user) && $feature->isAvailableTo($user)) {
                $switchOn($user, $feature);
                $switched++;
            }
        }

        if ($switched > 0) {
            Toast::success(__('Switched on. Change it any time in Settings, under Product features.'));
        }

        return back();
    }

    /**
     * Not the full offer rule: a click after the last product got a category,
     * or after "Not now" in another tab, still means yes.
     */
    public function switchOn(Request $request, AiPromptPlace $place, SwitchOnAiFeature $switchOn): RedirectResponse
    {
        $user = $this->user($request);

        abort_unless($place->feature()->isAvailableTo($user), 403);

        $switchOn($user, $place->feature());

        return back();
    }

    public function dismiss(Request $request, AiPromptPlace $place): Response
    {
        $place->dismissFor($this->user($request));

        return response()->noContent();
    }
}
