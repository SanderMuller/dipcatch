<?php declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Rules\CurrentPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * A new address must ask for the password. An address change leaves the
 * account unverified, and a reset or social login to an unverified address
 * claims the account and wipes its two-factor and passkeys. Without this, a
 * stolen session is enough to take it over.
 */
final class UpdateProfileRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'name' => $rules->string()->required()->max(255),
            'email' => $rules->email(defaults: false)
                ->required()
                ->max(255)
                ->rule(Rule::unique(User::class)->ignore($this->account()->id)),
            ...($this->changesEmail() ? [
                'current_password' => $rules->string()->required()->rule(new CurrentPassword()),
            ] : []),
        ];
    }

    /** Compared without case: the model stores the address lower-case. */
    public function changesEmail(): bool
    {
        return Str::lower($this->typedEmail()) !== Str::lower($this->account()->email);
    }

    /** The unique rule compares byte for byte. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => $this->changesEmail() ? Str::lower($this->typedEmail()) : $this->account()->email,
        ]);
    }

    private function typedEmail(): string
    {
        $email = $this->input('email');

        return is_string($email) ? $email : '';
    }

    private function account(): User
    {
        $user = $this->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
