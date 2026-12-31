<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Support\UrlNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class HideShopRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'host' => $rules->string()->required()->max(253),
        ];
    }

    /** The host as `hidden_shops.host` holds it. */
    public function host(): string
    {
        $host = $this->safe()->string('host')->toString();

        abort_if(filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false || ! str_contains($host, '.'), 422);

        return UrlNormalizer::normalizeHost($host);
    }
}
