<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Support\Iso4217;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * A shop's page to read: for a new product, or for one the account tracks.
 */
final class ProbeShopRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        // Each selector is stored in a 255-character column.
        $tooLong = 'A selector can be at most 255 characters.';

        return [
            'url' => $rules->string('Link')->required('Paste a product link above.')->max(2048),
            'product_id' => $rules->string()->nullable()->max(36),
            'finding_id' => $rules->integer()->nullable()->min(1),
            // A key can be an offer URL, so longer than a name.
            'variant_key' => $rules->string()->nullable()->max(2048),
            'selectors' => $rules->array()->nullable(),
            'selectors.price' => $rules->string()->requiredWith('selectors')->message('Price selector is required.')->max(255)->message($tooLong),
            'selectors.title' => $rules->string()->nullable()->max(255)->message($tooLong),
            'selectors.image' => $rules->string()->nullable()->max(255)->message($tooLong),
            'currency' => $rules->string('Currency')->nullable()->in(Iso4217::CODES),
        ];
    }

    /**
     * The person's own selectors, or none.
     *
     * @return array{}|array{price: ?string, title: ?string, image: ?string}
     */
    public function selectors(): array
    {
        $input = $this->safe();
        $price = $input->nullableString('selectors.price');

        return $price === null ? [] : [
            'price' => $price,
            'title' => $input->nullableString('selectors.title'),
            'image' => $input->nullableString('selectors.image'),
        ];
    }
}
