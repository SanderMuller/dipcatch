<?php declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Rules\CurrentPassword;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** An action that asks for the account's own password again. */
final class ConfirmPasswordRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'password' => $rules->string()->required()->rule(new CurrentPassword()),
        ];
    }
}
