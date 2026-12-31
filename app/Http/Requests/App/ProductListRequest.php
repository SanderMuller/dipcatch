<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Support\ProductList\ProductListFilter;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * The product list's filters, from its address. Nothing in it is refused: an
 * old bookmark or a mistyped address still opens the page, unfiltered.
 */
final class ProductListRequest extends FormRequest
{
    use HasFluentRules;

    private const array FILTERS = ['q', 'status', 'category', 'shop', 'discounted', 'bestBuy', 'onList', 'sort'];

    /** The sort this browser last chose, read before the first render. */
    public const string SORT_COOKIE = 'products_sort';

    /** On the request of a person who picks a sort, not of a link that carries one. */
    private const string REMEMBER_SORT_HEADER = 'X-Remember-Sort';

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return array_fill_keys(self::FILTERS, $rules->string()->nullable());
    }

    public function filter(): ProductListFilter
    {
        $remembered = $this->cookie(self::SORT_COOKIE);

        return ProductListFilter::fromInput($this->safe(), is_string($remembered) ? $remembered : null);
    }

    /** Whether to remember the sort for the next visit: only one the list offers. */
    public function picksSort(): bool
    {
        return $this->hasHeader(self::REMEMBER_SORT_HEADER) && ProductListFilter::isSort($this->safe()->nullableString('sort'));
    }

    protected function prepareForValidation(): void
    {
        $this->replace(array_filter($this->all(self::FILTERS), is_string(...)));
    }
}
