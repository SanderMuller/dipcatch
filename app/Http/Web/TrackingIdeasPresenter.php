<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\TrackingIdea;
use App\Models\User;
use App\Support\TrackingIdeaChecklist;

/**
 * The getting-started checklist of things people buy again and again.
 */
final class TrackingIdeasPresenter
{
    /**
     * Ticked items stay in their group, so the list does not jump under the
     * pointer. Only "not for me" takes an item out.
     *
     * @return array{hidden: bool, total: int, handled: int, groups: list<array{label: string, ideas: list<array{value: string, label: string, state: 'open'|'tracked'|'done'}>}>, skipped: list<array{value: string, label: string}>}
     */
    public static function of(User $user): array
    {
        $checklist = TrackingIdeaChecklist::for($user);
        $groups = [];

        foreach (TrackingIdea::cases() as $idea) {
            if (in_array($idea, $checklist->skipped, strict: true)) {
                continue;
            }

            $groups[$idea->group()->value]['label'] = $idea->group()->label();
            $groups[$idea->group()->value]['ideas'][] = [
                'value' => $idea->value,
                'label' => $idea->label(),
                'state' => match (true) {
                    in_array($idea, $checklist->tracked, strict: true) => 'tracked',
                    in_array($idea, $checklist->done, strict: true) => 'done',
                    default => 'open',
                },
            ];
        }

        return [
            'hidden' => $user->tracking_ideas_hidden_at !== null,
            'total' => $checklist->total(),
            'handled' => $checklist->handled(),
            'groups' => array_values($groups),
            'skipped' => array_map(static fn (TrackingIdea $idea): array => ['value' => $idea->value, 'label' => $idea->label()], $checklist->skipped),
        ];
    }
}
