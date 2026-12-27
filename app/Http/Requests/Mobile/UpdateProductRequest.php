<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** A new name, a pause, or both; a field left out stays as it is. */
final class UpdateProductRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'title' => $rules->string()->sometimes()->required()->max(255),
            'paused' => $rules->boolean()->sometimes()->required(),
        ];
    }

    public function title(): ?string
    {
        return $this->safe()->has('title') ? $this->safe()->string('title')->toString() : null;
    }

    public function paused(): ?bool
    {
        return $this->safe()->has('paused') ? $this->safe()->boolean('paused') : null;
    }
}
