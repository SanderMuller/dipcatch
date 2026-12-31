<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * The shops the user is not going to this time. In the URL, so a printed or
 * shared link keeps the choice, and a new visit starts with every shop.
 */
final class ShoppingListRequest extends FormRequest
{
    use HasFluentRules;

    private const int MAX_HOSTS = 200;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'skip' => $rules->array()->max(self::MAX_HOSTS)->each($rules->string()),
        ];
    }

    /**
     * @return list<string>
     */
    public function skippedHosts(): array
    {
        return array_values(array_filter($this->safe()->array('skip'), is_string(...)));
    }

    /** Whatever a hand-edited link carries, only hosts reach the grouping. */
    protected function prepareForValidation(): void
    {
        $hosts = array_filter(
            Arr::wrap($this->input('skip')),
            static fn (mixed $host): bool => is_string($host) && $host !== '' && mb_strlen($host) <= 255,
        );

        $this->replace(['skip' => array_slice(array_values(array_unique($hosts)), 0, self::MAX_HOSTS)]);
    }
}
