<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\PriceDisplay;
use App\Enums\ProductCategory;
use App\Http\Requests\App\Concerns\AlertFieldRules;
use App\Support\Iso4217;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateProductRequest extends FormRequest
{
    use AlertFieldRules;
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'title' => $rules->string('Title')->required()->max(255),
            'image_url' => $rules->httpUrl('Image URL')->nullable()->max(2048),
            'currency' => $rules->string('Currency')->required()->in(Iso4217::CODES),
            'active' => $rules->boolean('Tracking active')->required(),
            'category' => $rules->string('Category')->nullable()->in(ProductCategory::values()),
            // As the form loaded it. The category can be written by the AI
            // while the form is open, so a comparison with the stored one
            // would read that as a clear.
            'loaded_category' => $rules->string()->nullable(),
            'price_display' => $rules->string('Show the price as')->nullable()->in(PriceDisplay::class),
            ...$this->alertFieldRules($rules),
        ];
    }

    public function category(): ?ProductCategory
    {
        return ProductCategory::tryFrom($this->safe()->nullableString('category', '') ?? '');
    }

    /** An untouched field is not a choice. */
    public function choosesCategory(): bool
    {
        $input = $this->safe();

        return $input->nullableString('category') !== $input->nullableString('loaded_category');
    }

    public function priceDisplay(): ?PriceDisplay
    {
        return PriceDisplay::tryFrom($this->safe()->nullableString('price_display', '') ?? '');
    }
}
