<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SupportRequestType;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * What a link beside a shop fills in on the support form. Nothing in it is
 * refused: a mistyped address still opens the form.
 */
final class SupportPageRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'type' => $rules->string()->nullable(),
            'shop_url' => $rules->string()->nullable(),
        ];
    }

    public function type(): SupportRequestType
    {
        return SupportRequestType::tryFrom($this->safe()->nullableString('type') ?? '') ?? SupportRequestType::Feedback;
    }

    public function shopUrl(): string
    {
        return $this->safe()->nullableString('shop_url') ?? '';
    }

    protected function prepareForValidation(): void
    {
        $this->replace(array_filter($this->all(['type', 'shop_url']), is_string(...)));
    }
}
