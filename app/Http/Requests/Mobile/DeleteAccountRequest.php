<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** The account's own address, typed again to confirm the deletion. */
final class DeleteAccountRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'email' => $rules->string()->required()->max(255),
        ];
    }

    public function confirms(User $user): bool
    {
        return mb_strtolower($this->safe()->string('email')->trim()->toString()) === mb_strtolower($user->email);
    }
}
