<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Actions\Products\SearchProductsOnTheWeb;
use App\Support\TypedLink;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** What someone typed in the wizard's one input: a shop link, or a product name. */
final class NameSearchRequest extends FormRequest
{
    use HasFluentRules;

    /** A link keeps the shop check's own limits. */
    private const int NAME_MAX_LENGTH = 200;

    private const int NAME_MIN_LENGTH = 3;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        $query = $this->input('query');

        if (is_string($query) && TypedLink::in($query) !== null) {
            return ['query' => $rules->string()->required()];
        }

        return [
            'query' => $rules->string(__('Product name'))
                ->required()
                ->between(self::NAME_MIN_LENGTH, self::NAME_MAX_LENGTH)
                // Without the search operators, which are no part of a name.
                ->rule(static function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && mb_strlen(trim($value)) >= self::NAME_MIN_LENGTH && mb_strlen(SearchProductsOnTheWeb::searchTextOf($value)) < self::NAME_MIN_LENGTH) {
                        $fail(__('Type at least 3 characters of the product name, or paste a link.'));
                    }
                }),
        ];
    }

    public function typed(): string
    {
        return $this->safe()->string('query')->trim()->toString();
    }

    public function link(): ?string
    {
        return TypedLink::in($this->typed());
    }
}
