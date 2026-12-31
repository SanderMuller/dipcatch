<?php declare(strict_types=1);

use App\PriceAdapters\Hosts\VomarAdapter;

beforeEach(function (): void {
    $this->adapter = new VomarAdapter();
});

test('skips a host that is not vomar.nl', function (): void {
    expect($this->adapter->extract('https://other.com/p/1', vomarPage())->isSkip())->toBeTrue();
});

test('reads price, title, pack size and image from the Nuxt payload', function (): void {
    $result = $this->adapter->extract('https://www.vomar.nl/producten/vers/x/x/119614', vomarPage());

    expect($result->isSuccess())->toBeTrue()
        ->and($result->snapshot?->price)->toBe('2.39')
        ->and($result->snapshot?->currency)->toBe('EUR')
        ->and($result->snapshot?->title)->toBe('Aardappelgratin Kaas')
        ->and($result->snapshot?->packSize)->toBe('500 gram')
        ->and($result->snapshot?->packSizeAuthoritative)->toBeTrue()
        ->and($result->snapshot?->imageUrl)
        ->toBe('https://d3vricquk1sjgf.cloudfront.net/product-images/21070f17-ce64-430b-ae24-ef8572a67a37.png');
});

test('leaves a stored EAN alone, because the page states none', function (): void {
    $snapshot = $this->adapter->extract('https://www.vomar.nl/producten/vers/x/x/119614', vomarPage())->snapshot;

    expect($snapshot?->gtin)->toBeNull()
        ->and($snapshot?->gtinAuthoritative)->toBeFalse();
});

test('a product without contents or images is still priced', function (): void {
    $snapshot = $this->adapter->extract('https://www.vomar.nl/producten/vers/x/x/119614', vomarPage(contents: null, withImage: false))->snapshot;

    expect($snapshot?->price)->toBe('2.39')
        ->and($snapshot?->packSize)->toBeNull()
        ->and($snapshot?->imageUrl)->toBeNull();
});

test('the id in the URL decides which record wins', function (): void {
    $snapshot = $this->adapter->extract('https://www.vomar.nl/producten/vers/x/x/999999', vomarPage())->snapshot;

    expect($snapshot?->title)->toBe('Other product')
        ->and($snapshot?->price)->toBe('99.99');
});

test('a page that cannot be read fails with a Vomar-specific reason', function (string $url, string $page, string $reason): void {
    $result = $this->adapter->extract($url, $page);

    expect($result->isSuccess())->toBeFalse()
        ->and($result->failureReason)->toBe($reason);
})->with([
    'no payload' => ['https://www.vomar.nl/producten/vers/x/x/119614', fn (): string => '<html><body>x</body></html>', 'vomar_no_payload'],
    'another article' => ['https://www.vomar.nl/producten/vers/x/x/888888', fn (): string => vomarPage(), 'vomar_no_product'],
    'a URL that names no article' => ['https://www.vomar.nl/producten/vers', fn (): string => vomarPage(), 'vomar_no_product_id'],
    'no price' => ['https://www.vomar.nl/producten/vers/x/x/119614', fn (): string => vomarPage(price: null), 'vomar_no_price'],
    'a price in words' => ['https://www.vomar.nl/producten/vers/x/x/119614', fn (): string => vomarPage(price: 'op aanvraag'), 'vomar_no_price'],
]);
