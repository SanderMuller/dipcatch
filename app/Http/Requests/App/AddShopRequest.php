<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** A page the account previewed, by the token the preview came with. */
final class AddShopRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'draft' => $rules->string()->required()->max(65535),
        ];
    }

    public function draft(): string
    {
        return $this->safe()->string('draft')->toString();
    }
}
