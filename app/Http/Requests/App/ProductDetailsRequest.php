<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** The name and photo of the wizard's first step, and the step to go to after it. */
final class ProductDetailsRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'title' => $rules->string('Title')->required()->max(255),
            'image_url' => $rules->httpUrl('Image URL')->nullable()->max(2048),
            'step' => $rules->integer()->required()->in([2, 3]),
        ];
    }
}
