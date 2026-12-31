<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** A page that could not be read, by the token the failed check came with. */
final class KeepLinkRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'token' => $rules->string()->required()->max(65535),
        ];
    }

    public function token(): string
    {
        return $this->safe()->string('token')->toString();
    }
}
