<?php declare(strict_types=1);

namespace App\Http\Extension;

use App\Actions\Shops\ProbeOutcome;
use App\Enums\ExtensionErrorCode;
use App\Enums\ProbeFailure;
use App\PriceAdapters\VariantCandidate;
use App\Support\Drafts\DraftFailure;
use App\Support\MoneyFormatter;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A refusal in the one error shape of the extension's and the app's API:
 * `{ "error": { "code", "message", "actions", "details" } }`.
 *
 * Not reported: a code is an answer they show their user, such as a page that
 * is not a shop. `TryAgainLater` is the exception: report its cause first.
 */
final class ExtensionError extends RuntimeException implements Responsable, ShouldntReport
{
    /**
     * @param  list<string>  $actions
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly ExtensionErrorCode $errorCode,
        public readonly array $actions = [],
        public readonly array $details = [],
        ?string $message = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message ?? $errorCode->message());
    }

    public static function of(ExtensionErrorCode $code, ?string $message = null, ?int $retryAfter = null): self
    {
        return new self($code, $code->actions(), message: $message, retryAfter: $retryAfter);
    }

    public static function fromDraft(DraftFailure $failure): self
    {
        return self::of(ExtensionErrorCode::fromDraftFailure($failure));
    }

    public static function fromProbe(ProbeOutcome $outcome): self
    {
        if ($outcome->isDuplicate()) {
            return self::of(ExtensionErrorCode::Duplicate);
        }

        if ($outcome->isAmbiguous()) {
            return new self(
                ExtensionErrorCode::ChooseVariant,
                ExtensionErrorCode::ChooseVariant->actions(),
                ['variants' => array_map(static fn (VariantCandidate $variant): array => [
                    'key' => $variant->key,
                    'title' => $variant->title,
                    'price' => $variant->price,
                    'price_text' => MoneyFormatter::format($variant->price, $variant->currency),
                ], array_values($outcome->variants))],
            );
        }

        $failure = $outcome->errorCode;
        $code = ExtensionErrorCode::fromProbeFailure($failure);
        $context = $outcome->context ?? [];
        $details = [];

        if ($failure === ProbeFailure::NotAShop && is_array($context['leads'] ?? null)) {
            $details['leads'] = array_values(array_filter(
                $context['leads'],
                static fn (mixed $lead): bool => is_array($lead) && is_string($lead['host'] ?? null),
            ));
        }

        $retryAfter = $context['retry_after_seconds'] ?? null;

        return new self(
            $code,
            $code->actions($failure),
            $details,
            retryAfter: is_int($retryAfter) && $retryAfter > 0 ? $retryAfter : null,
        );
    }

    public function toResponse($request): JsonResponse
    {
        $response = response()->json(['error' => [
            'code' => $this->errorCode->value,
            'message' => $this->getMessage(),
            'actions' => $this->actions,
            'details' => (object) $this->details,
        ]], $this->errorCode->status());

        if ($this->retryAfter !== null) {
            $response->headers->set('Retry-After', (string) $this->retryAfter);
        }

        return $response;
    }

    /**
     * Whether a request belongs to the extension's or the app's API, so a framework
     * exception is rendered in this shape and `/mcp` keeps its own.
     */
    public static function appliesTo(Request $request): bool
    {
        return $request->is('api/extension/*', 'api/mobile/*');
    }
}
