<?php declare(strict_types=1);

namespace App\Http\Requests\Extension;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * A page to read, for a new product or for one product.
 */
final class PreviewPageRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'url' => $rules->string()->required()->max(2048),
            // A key can be an offer URL, so longer than a name; the column is text.
            'variant_key' => $rules->string()->nullable()->max(2048),
        ];
    }

    public function url(): string
    {
        return $this->string('url')->toString();
    }

    public function variantKey(): ?string
    {
        $key = $this->input('variant_key');

        return is_string($key) && $key !== '' ? $key : null;
    }
}
