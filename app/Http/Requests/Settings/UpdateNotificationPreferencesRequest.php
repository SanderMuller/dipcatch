<?php declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateNotificationPreferencesRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'notify_via_email' => $rules->boolean()->required(),
            'notify_via_filament' => $rules->boolean()->required(),
            'notify_via_push' => $rules->boolean()->required(),
        ];
    }
}
