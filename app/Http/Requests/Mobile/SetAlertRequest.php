<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * One price target: per unit, in the unit the app showed, or for the pack of
 * one shop. The minimums are those of `set_threshold` and the web form.
 */
final class SetAlertRequest extends FormRequest
{
    use HasFluentRules;

    public const string KIND_UNIT = 'unit';

    public const string KIND_PACK = 'pack';

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'kind' => $rules->string()->required()->in([self::KIND_UNIT, self::KIND_PACK]),
            'value' => $rules->numeric()
                ->required()
                ->between($this->isPerUnit() ? 0.0001 : 0.01, 99999999.9999),
            'unit' => $rules->string()->requiredIf('kind', self::KIND_UNIT)->max(16),
            'shop_id' => $rules->uuid()
                ->requiredIf('kind', self::KIND_PACK),
        ];
    }

    public function isPerUnit(): bool
    {
        return $this->input('kind') === self::KIND_UNIT;
    }
}
