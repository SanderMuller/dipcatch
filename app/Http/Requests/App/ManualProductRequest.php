<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Support\Iso4217;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class ManualProductRequest extends FormRequest
{
    use HasFluentRules;

    /** "eur" is a fair thing to type. Anything that is not three letters stays as typed, so the rule reports it. */
    protected function prepareForValidation(): void
    {
        $currency = $this->input('currency');

        if (is_string($currency)) {
            $this->merge(['currency' => Iso4217::normalize($currency) ?? $currency]);
        }
    }

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'title' => $rules->string('Title')->required()->max(255),
            'image_url' => $rules->httpUrl('Image URL')->nullable()->max(2048),
            'currency' => $rules->string('Currency')->required()->in(Iso4217::CODES),
        ];
    }
}
