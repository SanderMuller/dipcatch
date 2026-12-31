<?php declare(strict_types=1);

namespace App\Http\Requests\App\Concerns;

use App\Http\Web\SubmittedAlert;
use App\Models\Product;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;

/** The price alert fields of the edit page and of the wizard's last step. */
trait AlertFieldRules
{
    /**
     * @return array<string, FluentRuleContract>
     */
    private function alertFieldRules(FluentSchema $rules): array
    {
        return [
            'alert_state' => $rules->string()->required(),
            // A cent is a floor for money and a ceiling for a rate: a tablet
            // costs three hundredths of one, and a target above every real
            // value cannot be set at all.
            'unit_price_target' => $rules->numeric('Target price')->nullable()->min(0.0001),
            'pack_shop_id' => $rules->string('Pack')->nullable(),
            'remove_target' => $rules->boolean()->nullable(),
            'alert_helper' => $rules->string('Helper')->required()->in(['price', 'percent', 'amount']),
            'alert_helper_value' => $rules->numeric('My own price')->nullable()->min(0.01),
            'kept_suggestion' => $rules->string()->nullable(),
        ];
    }

    /**
     * @throws ValidationException when the form was not loaded for this product
     */
    public function alert(User $user, Product $product): SubmittedAlert
    {
        return SubmittedAlert::from($this->safe(), $user, $product);
    }
}
