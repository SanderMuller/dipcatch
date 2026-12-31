<?php declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Rules\CurrentPassword;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdatePasswordRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'current_password' => $rules->string()->required()->rule(new CurrentPassword()),
            'password' => $rules->password()->required()->confirmed(),
        ];
    }
}
