<?php declare(strict_types=1);

namespace App\Http\Requests\Extension;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreProductRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'draft' => FluentRule::string()->required(),
            'title' => FluentRule::string()->nullable()->max(255),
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
