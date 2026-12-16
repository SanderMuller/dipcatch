<?php declare(strict_types=1);

namespace App\Http\Requests\Extension;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreProductRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'draft' => $rules->string()->required(),
            'title' => $rules->string()->nullable()->max(255),
        ];
    }

    public function draft(): string
    {
        return $this->string('draft')->toString();
    }

    public function title(): ?string
    {
        $title = trim($this->string('title')->toString());

        return $title === '' ? null : $title;
    }
}
