<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class BillingPageRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'checkout' => $rules->string()->nullable(),
        ];
    }

    /** Stripe's checkout sent the customer back here. */
    public function checkoutDone(): bool
    {
        return $this->safe()->nullableString('checkout') === 'done';
    }

    /** A mistyped address still opens the page. */
    protected function prepareForValidation(): void
    {
        $this->replace(array_filter($this->all(['checkout']), is_string(...)));
    }
}
