<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\AiPromptPlace;
use App\Models\User;
use App\Support\AiPromptsOnPage;

/**
 * The offer of an AI feature at one place, for `<AiFeaturePrompt>`. Null when
 * it is not offered there. A page offers each feature once: the first place
 * to ask in a request gets it.
 */
final class AiPromptPresenter
{
    /**
     * @return array{place: string, feature: string, heading: string, text: string, switchedOnText: string}|null
     */
    public static function at(AiPromptPlace $place, User $user): ?array
    {
        $feature = $place->feature();

        if (! $feature->isOfferedTo($user, $place) || ! app(AiPromptsOnPage::class)->claim($feature)) {
            return null;
        }

        return [
            'place' => $place->value,
            'feature' => $feature->value,
            'heading' => __(':feature come with your Pro plan.', ['feature' => $feature->label()]),
            'text' => $place->text(),
            'switchedOnText' => $feature->switchedOnText(),
        ];
    }
}
