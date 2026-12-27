<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Actions\Products\SearchProductsOnTheWeb;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** A product name, with the limits of the website's search. */
final class SearchProductsRequest extends FormRequest
{
    use HasFluentRules;

    public const int MIN_LENGTH = 3;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'q' => $rules->string()->required()->between(self::MIN_LENGTH, 200),
        ];
    }

    /** The name without search operators, as the website searches it. */
    public function searchText(): string
    {
        return SearchProductsOnTheWeb::searchTextOf($this->safe()->string('q')->toString());
    }
}
