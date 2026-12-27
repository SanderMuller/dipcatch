<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** Alerts to mark as read. Without `ids`, all of them; an empty list marks none. */
final class ReadNotificationsRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'ids' => $rules->list()
                ->sometimes()
                ->present()
                ->max(200)
                ->each($rules->uuid()
                    ->required()),
        ];
    }

    /**
     * @return list<string>|null  Null for every alert.
     */
    public function ids(): ?array
    {
        if (! $this->safe()->has('ids')) {
            return null;
        }

        /** @var list<string> */
        return $this->safe()->array('ids');
    }
}
