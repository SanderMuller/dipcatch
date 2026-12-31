<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** One row of the daily dataset, suggested for a product. */
final class CatalogueSuggestionRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'chain' => $rules->string()->required()->max(255),
            'external_id' => $rules->string()->required()->max(255),
        ];
    }

    public function chain(): string
    {
        return $this->safe()->string('chain')->toString();
    }

    public function externalId(): string
    {
        return $this->safe()->string('external_id')->toString();
    }
}
