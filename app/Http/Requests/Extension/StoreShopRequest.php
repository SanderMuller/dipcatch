<?php declare(strict_types=1);

namespace App\Http\Requests\Extension;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreShopRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'keep_as_link' => FluentRule::boolean()->nullable(),
            'draft' => FluentRule::string()->requiredIf(! $this->keepsAsLink())->prohibitedIf($this->keepsAsLink()),
            'url' => FluentRule::string()->requiredIf($this->keepsAsLink())->max(2048),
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
