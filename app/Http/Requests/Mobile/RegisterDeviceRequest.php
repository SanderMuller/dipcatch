<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class RegisterDeviceRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            // Google states no length; today's tokens stay under 300 characters.
            'push_token' => $rules->string()->required()->max(2048),
            'platform' => $rules->string()->required()->in(['android']),
            'app_version' => $rules->string()->required()->max(32),
        ];
    }
}
