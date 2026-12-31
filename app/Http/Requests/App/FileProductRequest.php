<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\ProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class FileProductRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'category' => $rules->string()->required()
                ->enum(ProductCategory::class),
        ];
    }

    public function category(): ProductCategory
    {
        return ProductCategory::from($this->safe()->string('category')->toString());
    }
}
