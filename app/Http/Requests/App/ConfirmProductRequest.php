<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** A product from a shop's page the account previewed, by the token the preview came with. */
final class ConfirmProductRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'draft' => $rules->string()->required()->max(65535),
            'title' => $rules->string('Title')->required()->max(255),
            'image_url' => $rules->httpUrl('Image URL')->nullable()->max(2048),
        ];
    }
}
