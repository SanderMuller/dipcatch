<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Requests\App\Concerns\AlertFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveProductAlertRequest extends FormRequest
{
    use AlertFieldRules;
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return $this->alertFieldRules($rules);
    }
}
