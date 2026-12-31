<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Models\User;
use App\Services\ProductSearch\NameSearchResult;
use App\Services\ProductSearch\NameSearchResults;
use App\Services\ProductSearch\NameSearchSource;
use App\Services\ProductSearch\NameSearchVerdict;
use App\Services\ProductSearch\WebNameSearch;
use App\Services\ProductSearch\WebNameSearchStatus;
use App\Support\SealedState;

/**
 * One name search, as its web search needs it: the text and the results the
 * gate judges, never what is in the input by then, and the verdict it gave,
 * so a second click does not ask the AI again.
 */
final readonly class NameSearchTicket
{
    private const string USE = 'name-search';

    /**
     * @param  string  $text  The text the listed results describe.
     * @param  list<string>  $titles  What was listed for it.
     * @param  bool  $hasFullMatch  A result holds every word of the text.
     * @param  bool  $isStored  A stored web search exists for the text: free at any cap.
     */
    public function __construct(
        public string $text,
        public array $titles,
        public bool $hasFullMatch,
        public bool $isStored,
        public bool $isCapSpent,
        public ?NameSearchVerdict $verdict = null,
    ) {}

    public static function open(User $user, string $sealed): ?self
    {
        $data = SealedState::open($user, self::USE, $sealed);
        $text = $data['text'] ?? null;
        $titles = $data['titles'] ?? null;
        $verdict = $data['verdict'] ?? null;

        if (! is_string($text) || ! is_array($titles)) {
            return null;
        }

        return new self(
            text: $text,
            titles: array_values(array_filter($titles, is_string(...))),
            hasFullMatch: ($data['hasFullMatch'] ?? null) === true,
            isStored: ($data['isStored'] ?? null) === true,
            isCapSpent: ($data['isCapSpent'] ?? null) === true,
            verdict: is_string($verdict) ? NameSearchVerdict::tryFrom($verdict) : null,
        );
    }

    public function seal(User $user): string
    {
        return SealedState::seal($user, self::USE, [
            'text' => $this->text,
            'titles' => $this->titles,
            'hasFullMatch' => $this->hasFullMatch,
            'isStored' => $this->isStored,
            'isCapSpent' => $this->isCapSpent,
            'verdict' => $this->verdict?->value,
        ]);
    }

    /** What a web search for the text adds to what is known about it. */
    public function after(WebNameSearch $outcome): self
    {
        return clone ($this, [
            'isCapSpent' => $this->isCapSpent || $outcome->status === WebNameSearchStatus::CapSpent,
            'verdict' => $outcome->verdict ?? $this->verdict,
        ]);
    }

    /** The results as far as the gate reads them: their titles, and whether one matches in full. */
    public function results(): NameSearchResults
    {
        return new NameSearchResults(
            items: array_map(static fn (string $title): NameSearchResult => new NameSearchResult(NameSearchSource::Catalogue, $title, shopLabel: '', host: '', url: ''), $this->titles),
            fullMatch: $this->hasFullMatch,
        );
    }

    /** Why the web search is off for this text, or null when it may run. */
    public function block(): ?string
    {
        $hint = $this->verdict?->hint();

        if ($hint !== null || ! $this->isCapSpent || $this->isStored) {
            return $hint;
        }

        return __('You have used today’s web searches. Paste a link, or try again tomorrow.');
    }
}
