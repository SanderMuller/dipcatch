<?php declare(strict_types=1);

namespace App\Http\Requests\Extension;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreShopRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'keep_as_link' => $rules->boolean()->nullable(),
            'draft' => $rules->string()->requiredIf(! $this->keepsAsLink())->prohibitedIf($this->keepsAsLink()),
            'url' => $rules->string()->requiredIf($this->keepsAsLink())->max(2048),
        ];
    }

    public function keepsAsLink(): bool
    {
        return $this->input('keep_as_link') === true;
    }

    public function draft(): string
    {
        return $this->string('draft')->toString();
    }

    public function url(): string
    {
        return $this->string('url')->toString();
    }
}
