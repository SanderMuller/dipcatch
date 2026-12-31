<?php declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Services\ShopDiscovery\ShoppersCountry;
use App\Support\Iso4217;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateRegionalPreferencesRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'default_currency' => $rules->string('Default currency')->required()->in(Iso4217::CODES),
            'country' => $rules->string('Country')->required()->in(array_keys(ShoppersCountry::options())),
            // An unknown one is saved as the default, not refused.
            'timezone' => $rules->string('Timezone')->nullable(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $currency = $this->input('default_currency');

        if (is_string($currency)) {
            $this->merge(['default_currency' => strtoupper(trim($currency))]);
        }
    }
}
