<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\TrackingIdeaMarkState;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class MarkTrackingIdeaRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'state' => $rules->string()->required()
                ->enum(TrackingIdeaMarkState::class),
        ];
    }
}
