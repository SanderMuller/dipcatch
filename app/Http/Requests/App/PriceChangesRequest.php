<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Web\PriceHistoryPresenter;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class PriceChangesRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'range' => $rules->string()->nullable(),
            'limit' => $rules->integer()->required()->min(1),
        ];
    }

    public function range(): string
    {
        return $this->safe()->nullableString('range') ?? PriceHistoryPresenter::DEFAULT_RANGE;
    }
}
