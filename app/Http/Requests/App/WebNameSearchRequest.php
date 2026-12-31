<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** A web search for a name that was searched before, by the token that search came with. */
final class WebNameSearchRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return ['ticket' => $rules->string()->required()];
    }

    public function ticket(): string
    {
        return $this->safe()->string('ticket')->toString();
    }
}
