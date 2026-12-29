<?php declare(strict_types=1);

namespace App\Support;

/**
 * Parses a free-text pack size (`"200 g"`, `"6 x 250 ml"`, `"20 stuks"`) into
 * a normalized quantity + unit, and renders a unit price from it.
 *
 * See specs/unit-pricing.md Section 2 for the normative five-step algorithm
 * this implements.
 */
final readonly class PackSize
{
    /**
     * Mass unit aliases, ordered so a longer alias is tried before any alias
     * that is one of its prefixes (e.g. `gram` before `gr` before `g`) —
     * required for correct regex alternation matching.
     *
     * @var array<string, float> alias => multiplier to grams
     */
    private const array MASS_UNITS = [
        'kilogram' => 1000.0,
        'kilo' => 1000.0,
        'kg' => 1000.0,
        'gram' => 1.0,
        'gr' => 1.0,
        'g' => 1.0,
    ];

    /**
     * Volume unit aliases, same longest-alias-first ordering constraint as
     * {@see MASS_UNITS}.
     *
     * @var array<string, float> alias => multiplier to milliliters
     */
    private const array VOLUME_UNITS = [
        'milliliter' => 1.0,
        'centiliter' => 10.0,
        'deciliter' => 100.0,
        'liter' => 1000.0,
        'ltr' => 1000.0,
        'ml' => 1.0,
        'dl' => 100.0,
        'cl' => 10.0,
        'l' => 1000.0,
    ];

    /**
     * Piece vocabulary, singular + plural. `plakken` is deliberately excluded
     * — cheese fat-percentage markers (`"48+ plakken"`) must never become 48
     * pieces. Ordered longest-alias-first, same constraint as MASS_UNITS: a
     * plural always precedes the singular it contains, or the singular wins the
     * alternation and leaves a stray `s`.
     *
     * `capsules`, `cups` and `pads` are how coffee and cleaning products count
     * themselves. Without them `30 cups` parses to nothing at all.
     *
     * @var list<string>
     */
    private const array PIECE_WORDS = [
        // Plurals only: a singular is a dose ("1 kauwtablet per dag"), and a
        // second count makes the title ambiguous.
        'kauwtabletten', 'bruistabletten', 'zuigtabletten',
        'tabletten', 'capsules', 'capsule', 'sachets', 'tablets', 'pieces', 'rollen', 'zakjes', 'tablet', 'vellen',
        // English, as Amazon's international stores title a pack ("5 pieces", "60 count").
        // German, French, Italian and Spanish for the shops in those markets.
        'stück', 'stueck', 'pièces', 'unités', 'unites', 'pezzi', 'piezas', 'unidades',
        'stuks', 'zakje', 'count', 'tabl', 'sach', 'caps', 'stuk', 'pack', 'cups', 'pads', 'pcs',
        'cps', 'stk', 'rol', 'vel', 'cup', 'pad', 'st', 'tb',
    ];

    /**
     * Words that make a `TB` a terabyte rather than a tablet.
     *
     * `75TB` is how a Dutch drugstore writes seventy-five tablets, and it is on
     * every listing of the shops that use it. It is also how a shop writes the
     * size of a disk, and reading a 2 TB drive as two tablets would price it
     * per half-disk. The abbreviation is kept and the one context that steals
     * it is removed, the same way `vel` is dropped when another piece word is
     * present.
     */
    private const string STORAGE_PATTERN = '/\b(?:ssd|hdd|nvme|harde\s?schijf|micro\s?sd|geheugenkaart)\b/iu';

    /**
     * A number token, comma-decimal aware, that never starts a size token
     * when directly suffixed with `+` or `%` (`"48+"`, `"40%"`).
     */
    private const string NUMBER = '(\d+(?:[.,]\d+)?)(?![%+])';

    /** Lengths, which no size is read in: a count followed by one measures, it does not count. */
    private const string LENGTH_UNITS = 'mm|cm|dm|m|meter|metre|km|inch|inches|ft';

    /**
     * How many decimals a unit price is carried at. Matches the scale of the
     * columns that store one and the bcmath scale the drop engine compares at,
     * so a figure does not lose precision by being written down.
     */
    public const int VALUE_DECIMALS = 4;

    private function __construct(
        public float $quantity,
        public string $unit,
    ) {}

    public static function parse(?string $text): ?self
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $massAlt = self::alternation(array_keys(self::MASS_UNITS));
        $volumeAlt = self::alternation(array_keys(self::VOLUME_UNITS));
        $pieceAlt = self::alternation(self::PIECE_WORDS);

        // Sheets (`vel`/`vellen`) are per-roll detail, not a separate pack
        // count: drop them whenever another piece token exists anywhere in
        // the string, before multipack detection *and* bucket collection —
        // otherwise "8 rollen à 200 vel" would resolve as an à-multipack
        // (1600 vel) instead of the spec's intended 8 rollen.
        $nonVelPieceAlt = self::alternation(array_values(array_diff(self::PIECE_WORDS, ['vel', 'vellen'])));
        if (preg_match('/' . self::NUMBER . '\s*(?:' . $nonVelPieceAlt . ')\b/iu', $text) === 1) {
            $text = preg_replace('/' . self::NUMBER . '\s*(?:vellen|vel)\b/iu', ' ', $text) ?? $text;
        }

        // A terabyte is not a tablet. Dropped before any bucket is collected,
        // so a disk whose title also states grams still reads as grams.
        if (preg_match(self::STORAGE_PATTERN, $text) === 1) {
            $text = preg_replace('/' . self::NUMBER . '\s*tb\b/iu', ' ', $text) ?? $text;
        }

        // Step 1: whole-string rejects.
        if (preg_match('/\d[\d.,]*\s*[-\x{2013}]\s*\d/u', $text) === 1) {
            return null;
        }

        if (preg_match('/' . self::NUMBER . '\s*(?:' . $massAlt . '|' . $volumeAlt . '|' . $pieceAlt . ')\b\s*\+\s*\d/iu', $text) === 1) {
            return null;
        }

        // Step 2: multipack patterns.
        $sizeUnitAlt = $massAlt . '|' . $volumeAlt . '|' . $pieceAlt;

        preg_match_all('/' . self::NUMBER . '\s*[x\x{00D7}]\s*' . self::NUMBER . '\s*(' . $sizeUnitAlt . ')\b/iu', $text, $formA, PREG_SET_ORDER);
        preg_match_all(self::eachFormPattern(), $text, $formB, PREG_SET_ORDER);
        preg_match_all('/' . self::NUMBER . '-pack\b/i', $text, $formC, PREG_SET_ORDER);
        preg_match_all(self::sizeFirstCrossFormPattern(), $text, $formD, PREG_SET_ORDER);

        $multipackCount = count($formA) + count($formB) + count($formC) + count($formD);

        if ($multipackCount > 1) {
            return null;
        }

        if ($multipackCount === 1) {
            if ($formA !== []) {
                return self::resolveCountedMultipack(array_values($formA[0]));
            }

            if ($formB !== []) {
                return self::resolveCountedMultipack(array_values($formB[0]));
            }

            // `330 ml x 24`: the same pack as `24 x 330 ml`, written size first.
            if ($formD !== []) {
                return self::resolveCountedMultipack([$formD[0][0], $formD[0][3], $formD[0][1], $formD[0][2]]);
            }

            return self::resolvePackMultipack($formC[0], $text, $massAlt, $volumeAlt);
        }

        // Step 3-5: collect size tokens into buckets and pick by precedence.
        $massValues = self::collectValues($text, $massAlt, self::MASS_UNITS);
        if ($massValues !== []) {
            return self::fromDistinctBucket($massValues, 'g');
        }

        $volumeValues = self::collectValues($text, $volumeAlt, self::VOLUME_UNITS);
        if ($volumeValues !== []) {
            return self::fromDistinctBucket($volumeValues, 'ml');
        }

        $pieceValues = self::collectValues($text, $pieceAlt, units: null);
        if ($pieceValues !== []) {
            return self::fromDistinctBucket($pieceValues, 'piece');
        }

        return null;
    }

    /**
     * Rebuild a value object from already-normalized storage (the `shops`
     * pack columns). Returns null for an unknown unit or an unusable
     * quantity, so bad stored data renders no unit price instead of a wrong
     * one.
     */
    public static function of(float $quantity, string $unit): ?self
    {
        if (! in_array($unit, ['g', 'ml', 'piece'], strict: true)) {
            return null;
        }

        return self::make($quantity, $unit);
    }

    /**
     * Resolve the pack size a snapshot implies. The structured size wins; the
     * product title is parsed when the source states no readable size. That
     * holds for an authoritative source too: its title is the shop's own word,
     * and an empty size field there left the product with no price per unit
     * at all. `$authoritative` decides only what the caller does with a null
     * here — an authoritative source with no size and no title size clears
     * the stored one (spec Section 4).
     *
     * One exception, in {@see StatedPackSize::wholePack()}: a shop that states
     * the size of a single item while its own title counts the items has
     * described the item, not the pack. `$wholePack` turns it off, for a size
     * the shop's own unit price confirms. `$countsItems` reads a title as
     * {@see StatedPackSize::fromTitle()} does for a thing rather than its contents.
     */
    public static function resolve(?string $packSize, bool $authoritative, ?string $title, bool $wholePack = false, bool $countsItems = false): ?self
    {
        $parsed = self::parse($packSize);

        if ($parsed !== null) {
            return StatedPackSize::wholePack($parsed, $title, confirmed: $wholePack, countsItems: $countsItems) ?? $parsed;
        }

        return StatedPackSize::fromTitle($title, $countsItems);
    }

    /** A number followed by a piece word, for a caller that needs its position. */
    public static function pieceCountPattern(): string
    {
        return '/' . self::NUMBER . '\s*(?:' . self::alternation(self::PIECE_WORDS) . ')\b/iu';
    }

    /** A number followed by a weight or volume unit, same purpose. */
    public static function sizePattern(): string
    {
        return '/' . self::NUMBER . '\s*(?:' . self::alternation(array_keys(self::MASS_UNITS))
            . '|' . self::alternation(array_keys(self::VOLUME_UNITS)) . ')\b/iu';
    }

    /**
     * True when the title writes its multipack as `<count> x <size>`,
     * `<size> x <count>` or `<count> stuks à <size>`. Each form counts the
     * items already, so no other count in the title multiplies it again.
     */
    public static function hasCrossForm(string $title): bool
    {
        return preg_match(self::crossFormPattern(), $title) === 1
            || preg_match(self::sizeFirstCrossFormPattern(), $title) === 1
            || preg_match(self::eachFormPattern(), $title) === 1;
    }

    /** `<count> [word] à <size><unit>`: "6 blikjes à 330 ml", "15 stuks à 20 g". */
    private static function eachFormPattern(): string
    {
        $sizeUnitAlt = self::alternation(array_keys(self::MASS_UNITS))
            . '|' . self::alternation(array_keys(self::VOLUME_UNITS))
            . '|' . self::alternation(self::PIECE_WORDS);

        return '/' . self::NUMBER . '\s*(?:\S+\s+)?\x{00E0}\s*' . self::NUMBER . '\s*(' . $sizeUnitAlt . ')\b/iu';
    }

    /**
     * `<size><unit> x <count>`, as British and Amazon listings write a
     * multipack: "330ml x 24", "350 ml x4". The count carries no unit and no
     * decimal, so "20 cm x 30" (no unit read) and "1 kg x 2,5" stay out, and
     * no length either: "Bakvorm 2 l x 24 cm" is a 2 litre tin, 24 cm across.
     * Nor a free one beside it, "50 g x 3 + 1 gratis", which no count reads.
     */
    public static function sizeFirstCrossFormPattern(): string
    {
        $sizeAlt = self::alternation(array_keys(self::MASS_UNITS)) . '|' . self::alternation(array_keys(self::VOLUME_UNITS));

        return '/' . self::NUMBER . '\s*(' . $sizeAlt . ')\s*[x\x{00D7}]\s*(\d+)(?![\d.,])(?!\s*\+)(?!\s*(?:' . $sizeAlt . '|' . self::alternation(self::PIECE_WORDS) . '|' . self::LENGTH_UNITS . ')\b)(?!\s*["\x{2033}])/iu';
    }

    /** `<count> x <size><unit>`, the shape every caller here looks for first. */
    public static function crossFormPattern(): string
    {
        $sizeUnitAlt = self::alternation(array_keys(self::MASS_UNITS))
            . '|' . self::alternation(array_keys(self::VOLUME_UNITS))
            . '|' . self::alternation(self::PIECE_WORDS);

        return '/' . self::NUMBER . '\s*[x\x{00D7}]\s*' . self::NUMBER . '\s*(' . $sizeUnitAlt . ')\b/iu';
    }

    public function isSameSizeAs(?self $other): bool
    {
        return $other instanceof self
            && $other->unit === $this->unit
            && abs($other->quantity - $this->quantity) < 0.0001;
    }

    /**
     * `price / quantity × 1000` for mass/volume, `price / count` for pieces.
     * Returns a plain decimal string (no thousands separator), or null when
     * the price or the quantity is not usable.
     *
     * The value, not the display: it is what gets stored, compared and sent to
     * an MCP client. Four decimals because two cannot separate the things
     * people buy by the piece. A 400-tablet pack at €12,99 and an 800-tablet
     * pack at €21,99 are 18% apart per tablet and both used to read `0.03` —
     * indistinguishable in the field a shopper is meant to compare on, and in
     * the one a target is measured against. Anything under about fifty cents a
     * unit had the same problem: tablets, capsules, bags, wipes, cups.
     *
     * Render it with {@see MoneyFormatter::unitPrice()}, which drops back to
     * two decimals once the figure is large enough not to need more.
     */
    public function unitPriceFor(string $price): ?string
    {
        $value = $this->unitPriceValueFor($price);

        return $value === null ? null : number_format($value, self::VALUE_DECIMALS, '.', '');
    }

    /**
     * The same figure unrounded — what every comparison uses.
     */
    public function unitPriceValueFor(string $price): ?float
    {
        if (! is_numeric($price)) {
            return null;
        }

        $priceValue = (float) $price;

        if ($priceValue <= 0 || $this->quantity <= 0) {
            return null;
        }

        return $this->unit === 'piece'
            ? $priceValue / $this->quantity
            : $priceValue / $this->quantity * 1000;
    }

    /** `/kg`, `/l`, or `/piece` in the reader's language. */
    public function label(): string
    {
        return match ($this->unit) {
            'g' => '/kg',
            'ml' => '/l',
            default => (string) __('/piece'),
        };
    }

    /**
     * Resolve a `<count> [x×à] <count>-<unit>` match (Form A/B): the two
     * counts multiply, and the unit determines the resulting bucket.
     *
     * @param list<string> $match
     */
    private static function resolveCountedMultipack(array $match): ?self
    {
        $count1 = self::toNumber($match[1]);
        $count2 = self::toNumber($match[2]);
        $unit = strtolower($match[3]);
        $total = $count1 * $count2;

        if (array_key_exists($unit, self::MASS_UNITS)) {
            return self::make($total * self::MASS_UNITS[$unit], 'g');
        }

        if (array_key_exists($unit, self::VOLUME_UNITS)) {
            return self::make($total * self::VOLUME_UNITS[$unit], 'ml');
        }

        return self::make($total, 'piece');
    }

    /**
     * Resolve a `<count>-pack` match (Form C). A lone accompanying mass or
     * volume token multiplies through (`"6-pack 330 ml"` → 1980 ml); with no
     * such token the pack count itself is the piece count.
     *
     * @param list<string> $match
     */
    private static function resolvePackMultipack(array $match, string $text, string $massAlt, string $volumeAlt): ?self
    {
        $packCount = self::toNumber($match[1]);

        $massValues = self::collectValues($text, $massAlt, self::MASS_UNITS);
        if ($massValues !== []) {
            $distinct = array_unique(array_map(static fn (float $v): string => (string) round($v, 6), $massValues));

            return count($distinct) === 1
                ? self::make($packCount * $massValues[0], 'g')
                : null;
        }

        $volumeValues = self::collectValues($text, $volumeAlt, self::VOLUME_UNITS);
        if ($volumeValues !== []) {
            $distinct = array_unique(array_map(static fn (float $v): string => (string) round($v, 6), $volumeValues));

            return count($distinct) === 1
                ? self::make($packCount * $volumeValues[0], 'ml')
                : null;
        }

        return self::make($packCount, 'piece');
    }

    /**
     * @param non-empty-list<float> $values normalized quantities in the chosen bucket
     */
    private static function fromDistinctBucket(array $values, string $unit): ?self
    {
        $distinct = array_unique(array_map(static fn (float $v): string => (string) round($v, 6), $values));

        if (count($distinct) !== 1) {
            return null;
        }

        return self::make($values[0], $unit);
    }

    /**
     * Collect every size-token value for one unit alternation in the text,
     * normalized to grams/milliliters, or left as-is for pieces (`$units`
     * null).
     *
     * @param array<string, float>|null $units
     * @return list<float>
     */
    private static function collectValues(string $text, string $alt, ?array $units): array
    {
        preg_match_all('/' . self::NUMBER . '\s*(' . $alt . ')\b/iu', $text, $matches, PREG_SET_ORDER);

        $values = [];

        foreach ($matches as $match) {
            $amount = self::toNumber($match[1]);
            $unit = strtolower($match[2]);
            $values[] = $units === null ? $amount : $amount * $units[$unit];
        }

        return $values;
    }

    private static function make(float $quantity, string $unit): ?self
    {
        if (! is_finite($quantity) || $quantity <= 0) {
            return null;
        }

        if ($unit === 'piece' && fmod($quantity, 1.0) !== 0.0) {
            return null;
        }

        return new self($quantity, $unit);
    }

    private static function toNumber(string $raw): float
    {
        return (float) str_replace(',', '.', $raw);
    }

    /**
     * @param list<string> $aliases
     */
    private static function alternation(array $aliases): string
    {
        // Kept per process: the lists are constants, and matching the
        // catalogue parses thousands of names.
        /** @var array<string, string> $built */
        static $built = [];

        return $built[implode('|', $aliases)] ??= implode('|', array_map(
            static fn (string $alias): string => preg_quote($alias, '/'),
            $aliases,
        ));
    }
}
