<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Services\ProductSearch\NameSearchResult;
use App\Services\ProductSearch\NameSearchSource;
use App\Support\Favicon;
use App\Support\ImageUrl;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\URL;

/** `resources/js/types/wizard.ts` has the shape. */
final class NameSearchPresenter
{
    /**
     * @param  list<NameSearchResult>  $results
     * @return list<array{title: string, url: string, shop: array{host: string, name: string, favicon: string}, packSize: ?string, price: ?string, snippet: ?string, photo: ?string, fetchedPhoto: ?string}>
     */
    public static function rows(array $results): array
    {
        return array_map(self::row(...), $results);
    }

    /**
     * @return array{title: string, url: string, shop: array{host: string, name: string, favicon: string}, packSize: ?string, price: ?string, snippet: ?string, photo: ?string, fetchedPhoto: ?string}
     */
    private static function row(NameSearchResult $result): array
    {
        $photo = ImageUrl::safe($result->photoUrl);

        return [
            'title' => $result->title,
            'url' => $result->url,
            'shop' => ['host' => $result->host, 'name' => $result->shopLabel, 'favicon' => Favicon::url($result->host)],
            'packSize' => $result->packSize === '' ? null : $result->packSize,
            'price' => $result->price === null ? null : MoneyFormatter::format($result->price, 'EUR'),
            'snippet' => $result->snippet,
            'photo' => $photo === null ? null : ImageUrl::thumbnail($photo),
            // A supermarket's list has no photos; its page does. Signed, so
            // the address serves only a page this search listed.
            'fetchedPhoto' => $photo === null && $result->source === NameSearchSource::Catalogue
                ? URL::signedRoute('app.name-search.photo', ['url' => $result->url])
                : null,
        ];
    }
}
