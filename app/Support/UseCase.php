<?php declare(strict_types=1);

namespace App\Support;

/**
 * One use-case landing page: its slug, its own copy, and the shops it names.
 * The copy arrives already translated; {@see UseCases} owns it.
 */
final readonly class UseCase
{
    /**
     * @param  list<string>  $hosts
     * @param  list<string>  $tips
     * @param  list<array{q: string, a: string}>  $faq
     */
    public function __construct(
        public string $slug,
        public string $heading,
        /** The heading without its "Price alerts for" opening, for a list that already says it. */
        public string $label,
        public string $description,
        public string $intro,
        public string $example,
        public array $hosts,
        public array $tips,
        public array $faq,
    ) {}

    /**
     * The address in the given language, or in the one being rendered.
     */
    public function url(?string $locale = null): string
    {
        return MarketingUrl::to('use-case', ['slug' => $this->slug], $locale);
    }

    /**
     * Limited to hosts still in `site.supported_hosts`, so a shop dropped from
     * the config stops being promised here too.
     *
     * @return list<array{host: string, favicon: string, name: string, slug: string}>
     */
    public function shops(): array
    {
        $supported = [];
        foreach (SupportedShops::rows() as $row) {
            $supported[$row['host']] = $row;
        }

        $rows = [];
        foreach ($this->hosts as $host) {
            if (isset($supported[$host])) {
                $rows[] = $supported[$host];
            }
        }

        return $rows;
    }
}
