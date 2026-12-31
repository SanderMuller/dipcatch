<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Web\PriceHistoryPresenter;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * What the address of a product page carries. Nothing in it is refused: an
 * old bookmark or a mistyped address still opens the page.
 */
final class ProductPageRequest extends FormRequest
{
    use HasFluentRules;

    private const array PARAMETERS = ['range', 'add-shop', 'suggest', 'finding'];

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return array_fill_keys(self::PARAMETERS, $rules->string()->nullable());
    }

    public function range(): string
    {
        return $this->safe()->nullableString('range') ?? PriceHistoryPresenter::DEFAULT_RANGE;
    }

    /**
     * Whether a link that promised the add-shop form led here, and the shop
     * page that form checks on arrival. Anything but a web page is dropped.
     *
     * @return array{open: bool, start: ?array{url: string, findingId: ?int}}
     */
    public function addShop(): array
    {
        $url = $this->safe()->nullableString('suggest');
        $finding = $this->safe()->nullableString('finding');

        return [
            'open' => $this->safe()->boolean('add-shop'),
            'start' => $url === null || preg_match('#^https?://#i', $url) !== 1 ? null : [
                'url' => $url,
                'findingId' => $finding !== null && ctype_digit($finding) ? (int) $finding : null,
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->replace(array_filter($this->all(self::PARAMETERS), is_string(...)));
    }
}
