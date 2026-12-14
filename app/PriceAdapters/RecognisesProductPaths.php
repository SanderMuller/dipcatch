<?php declare(strict_types=1);

namespace App\PriceAdapters;

/**
 * An adapter for shops whose product pages often show no structured data in
 * the browser. Its pattern tells a product page from the address alone, on
 * each host the adapter owns: for the browser extension, and for the fetcher
 * when a shop redirects to one.
 */
interface RecognisesProductPaths extends OwnsHosts
{
    /**
     * A regular expression, without delimiters or flags, that matches the
     * path of a product page and of no other page. Written so PCRE and
     * JavaScript read it the same way.
     */
    public function productPathPattern(): string;
}
