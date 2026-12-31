<?php declare(strict_types=1);

use App\Http\Web\CardDetailsPresenter;
use App\Http\Web\DealPresenter;
use App\Models\Shop;
use App\Support\HeadlinePrice;
use App\Support\PromotionLabel;

it('states an announced deal in its terms and period', function (): void {
    $this->travelTo('2026-09-25 12:00:00');
    $shop = Shop::factory()->create(['url' => 'https://www.ah.nl/producten/product/wi183521/x', 'current_price' => '2.89']);
    $shop->forceFill([
        'promotion_starts_at' => '2026-09-27 22:00:00',
        'promotion_ends_at' => '2026-10-04 21:59:59',
        'promotion_label' => '25% korting',
    ])->save();

    expect(PromotionLabel::upcomingDeal($shop->refresh()))->toBe('25% korting · 28 Sep – 4 Oct')
        ->and(PromotionLabel::runningDeal($shop))->toBeNull();
});

it('names no upcoming deal once it runs', function (): void {
    $this->travelTo('2026-09-29 12:00:00');
    $shop = Shop::factory()->create(['current_price' => '2.17']);
    $shop->forceFill([
        'promotion_starts_at' => '2026-09-27 22:00:00',
        'promotion_ends_at' => '2026-10-04 21:59:59',
        'promotion_label' => '25% korting',
    ])->save();

    expect(PromotionLabel::upcomingDeal($shop->refresh()))->toBeNull();
});

/** An AH shop with next week's bonus announced, seen on 25 Sep. */
function announcedAhDeal(): Shop
{
    test()->travelTo('2026-09-25 12:00:00');
    $shop = Shop::factory()->create(['url' => 'https://www.ah.nl/producten/product/wi183521/x', 'current_price' => '2.89', 'currency' => 'EUR']);
    $shop->forceFill([
        'promotion_starts_at' => '2026-09-27 22:00:00',
        'promotion_ends_at' => '2026-10-04 21:59:59',
        'promotion_label' => '25% korting',
    ])->save();

    return $shop->refresh();
}

it('shows an announced deal on the card with its terms, its shop and its period', function (): void {
    expect(DealPresenter::of(announcedAhDeal(), showSource: false))
        ->toHaveKey('upcoming.terms', '25% korting')
        ->toHaveKey('upcoming.at', 'at Albert Heijn')
        ->toHaveKey('upcoming.period', '28 Sep – 4 Oct');
});

it('lists an announced deal in the hover details apart from the discount now', function (): void {
    $product = announcedAhDeal()->product()->firstOrFail()->load('shops');

    expect(CardDetailsPresenter::of($product, HeadlinePrice::of($product)))
        ->toHaveKey('upcoming', [['shop' => 'Albert Heijn', 'text' => '25% korting · 28 Sep – 4 Oct']])
        ->toHaveKey('deals', [])
        ->toHaveKey('drop', null);
});

it('shows a deal stated only as a price in the reader\'s money format', function (): void {
    $this->travelTo('2026-10-24 12:00:00');
    $shop = Shop::factory()->create(['url' => 'https://www.dirk.nl/boodschappen/x/mango/55252', 'current_price' => '1.79', 'currency' => 'EUR']);
    $shop->forceFill([
        'promotion_starts_at' => '2026-10-27 23:00:00',
        'promotion_ends_at' => '2026-11-03 22:59:59',
        'promotion_label' => '0.99',
    ])->save();

    expect(PromotionLabel::upcomingDeal($shop->refresh()))->toBe('€0.99 · 28 Oct – 3 Nov');

    $this->travelTo('2026-10-29 12:00:00');

    expect(PromotionLabel::runningDeal($shop))->toBe('€0.99 until 3 Nov')
        ->and(DealPresenter::of($shop))
        ->toHaveKey('source.quote', null);
});
