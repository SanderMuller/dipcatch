<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SupportRequestType;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

final class SendSupportRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'requestType' => $rules->string('Request type')
                ->required()
                ->in(array_column(SupportRequestType::cases(), 'value')),
            'shopUrl' => $rules->string('Shop URL')
                ->nullable()
                ->requiredIf('requestType', SupportRequestType::ShopRequest, SupportRequestType::ShopIssue)
                ->rule('url:http,https')
                ->max(2048),
            'message' => $rules->string('Message')
                ->required()
                ->between(10, 5000),
        ];
    }
}
