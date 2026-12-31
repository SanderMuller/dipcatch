<?php declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\TrackingIdea;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/** The address of the wizard. A value it does not know is left out, never refused. */
final class CreateProductPageRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'mode' => $rules->field()->nullable(),
            'idea' => $rules->field()->nullable(),
            'product' => $rules->field()->nullable(),
            'step' => $rules->field()->nullable(),
        ];
    }

    /** `manual` for a product filled in by hand, else `url`. */
    public function mode(): string
    {
        return $this->text('mode') === 'manual' ? 'manual' : 'url';
    }

    /** The getting-started idea the person came from. */
    public function idea(): ?TrackingIdea
    {
        return TrackingIdea::tryFrom($this->text('idea'));
    }

    /** Empty until step 1 saved a product. */
    public function productId(): string
    {
        return $this->text('product');
    }

    /** @return int<1, 3> */
    public function step(): int
    {
        return clamp((int) $this->text('step'), 1, 3);
    }

    private function text(string $key): string
    {
        $value = $this->safe()->input($key);

        return is_string($value) ? $value : '';
    }
}
