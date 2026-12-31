import { describe, expect, it } from 'vitest';
import type { PackChoice } from '@/types/alert';
import { chartLow, cheaperElsewhere, choosePack, floorToStored, isTarget, levels, money, ownPriceError, parseAmount, perShownUnit, pickTarget, smallerPack, startChoice, switchHelper, targetOf, typeOwnPrice } from './unitTarget';

function pack(shopId: string, perPack: number, price: number | null): PackChoice {
    return { shopId, host: `${shopId}.test`, shop: shopId, pack: `${perPack} l`, perPack, price, unitPrice: price === null ? null : price / perPack, ownerSize: null, ownerAmount: null, ownerUnit: null, shopSays: null };
}

// Per litre: 10 at the best, 12 at the other.
const big = pack('big', 1.5, 15);
const small = pack('small', 0.5, 6);
const packs = [big, small];

describe('parseAmount', () => {
    it.each([['5.50', 5.5], ['5,50', 5.5], [' 7 ', 7], [',5', 0.5], ['0', 0]])('reads %s', (text, amount) => {
        expect(parseAmount(text)).toBe(amount);
    });

    it.each(['', 'abc', '1.000,50', '-3', '5 euro', '1e3', '.'])('does not guess at "%s"', (text) => {
        expect(parseAmount(text)).toBeNull();
    });
});

describe('rounding', () => {
    it('rounds down to four decimals, so a target is never above the price it came from', () => {
        expect(floorToStored(10 / 3)).toBe(3.3333);
        expect(floorToStored(2 / 3)).toBe(0.6666);
    });

    it('keeps a price that floating point puts just under itself', () => {
        expect(floorToStored(0.57)).toBe(0.57);
    });

    it('stores no target for a price that rounds down to nothing', () => {
        expect(typeOwnPrice(startChoice(null, 'heavy', [pack('heavy', 1000, 5)]), [pack('heavy', 1000, 5)], '0.05').target).toBeNull();
    });
});

describe('the price for my pack', () => {
    it('becomes a price per unit', () => {
        expect(typeOwnPrice(startChoice(null, 'big', packs), packs, '12').target).toBe('8');
    });

    it('takes a decimal comma', () => {
        expect(typeOwnPrice(startChoice(null, 'small', packs), packs, '4,50').target).toBe('9');
    });

    it('shows the target as the price of the chosen pack', () => {
        expect(startChoice('8', 'big', packs).typed).toBe('12.00');
        expect(startChoice('8', null, packs).typed).toBe('12.00');
        expect(startChoice(null, 'big', packs).typed).toBe('');
    });

    it('keeps the target when another pack is chosen, and shows what it comes to there', () => {
        const other = choosePack(startChoice('8', 'big', packs), packs, 'small');

        expect(other).toMatchObject({ target: '8', packShopId: 'small', typed: '4.00' });
    });

    it('is no target when it is emptied, and a mistake when it is not a price', () => {
        const start = startChoice('8', 'big', packs);

        expect(typeOwnPrice(start, packs, '').target).toBeNull();
        expect(ownPriceError(typeOwnPrice(start, packs, ''), packs)).toBeNull();
        expect(typeOwnPrice(start, packs, 'cheap').target).toBeNull();
        expect(ownPriceError(typeOwnPrice(start, packs, 'cheap'), packs)).toBe('Enter a price, such as 5.50.');
        expect(ownPriceError(typeOwnPrice(start, packs, '0'), packs)).toBe('Enter a price, such as 5.50.');
    });
});

describe('the helpers', () => {
    it('takes a percentage off today’s best, whichever pack is chosen', () => {
        const percent = typeOwnPrice(switchHelper(startChoice(null, 'small', packs), packs, 'percent'), packs, '15');

        expect(percent.target).toBe('8.5');
        expect(choosePack(percent, packs, 'big')).toMatchObject({ target: '8.5', typed: '15' });
    });

    it('takes an amount off the price of the chosen pack, and again when the pack changes', () => {
        const amount = typeOwnPrice(switchHelper(startChoice(null, 'big', packs), packs, 'amount'), packs, '3');

        expect(amount.target).toBe('8');
        expect(choosePack(amount, packs, 'small').target).toBe('6');
    });

    it('refuses what cannot be worked out, and sets no target from it', () => {
        const percent = switchHelper(startChoice('8', 'big', packs), packs, 'percent');
        const amount = switchHelper(startChoice('8', 'small', packs), packs, 'amount');

        expect(ownPriceError(typeOwnPrice(percent, packs, '100'), packs)).toBe('Enter a percentage between 0 and 100.');
        expect(typeOwnPrice(percent, packs, '100').target).toBeNull();
        expect(ownPriceError(typeOwnPrice(amount, packs, '6'), packs)).toBe('Enter less than today’s price for your pack.');
        expect(ownPriceError(typeOwnPrice(amount, packs, '5.99'), packs)).toBeNull();
    });

    it('starts empty, and going back to a price shows the target again', () => {
        const percent = switchHelper(startChoice('8', 'big', packs), packs, 'percent');

        expect(percent).toMatchObject({ target: '8', typed: '' });
        expect(switchHelper(percent, packs, 'price').typed).toBe('12.00');
    });

    it('gives way to a level or the suggestion', () => {
        const percent = typeOwnPrice(switchHelper(startChoice(null, 'big', packs), packs, 'percent'), packs, '15');

        expect(pickTarget(percent, packs, 9)).toMatchObject({ target: '9', helper: 'price', typed: '13.50' });
        // The suggestion is stored as the server wrote it.
        expect(pickTarget(percent, packs, '7.1230')).toMatchObject({ target: '7.1230', helper: 'price', typed: '10.68' });
        expect(pickTarget(percent, packs, null)).toMatchObject({ target: null, typed: '' });
    });
});

describe('levels', () => {
    it('are 10, 20 and 30 percent under today’s best without a low on the chart', () => {
        expect(levels(packs, null).map((level) => level.name)).toEqual(['10% under today’s best', '20% under today’s best', '30% under today’s best']);
    });

    it('go back to the low on the chart, easiest to reach first', () => {
        expect(levels(packs, { lowest: 8.5 }).map((level) => level.name)).toEqual(['10% under today’s best', 'Back at the low on the chart', 'Under the low on the chart']);
    });

    it('leave out a low that today’s price already meets', () => {
        expect(chartLow(packs, { lowest: 9.95 })).toBeNull();
        expect(chartLow(packs, { lowest: 9.8 })).toBe(9.8);
    });

    it('are none without a price per unit', () => {
        expect(levels([pack('gone', 1, null)], null)).toEqual([]);
    });

    it('know the one that is set, at the precision it is stored in', () => {
        const third = 10 / 3;

        expect(isTarget({ target: String(floorToStored(third)) }, third)).toBe(true);
        expect(isTarget({ target: '3.33' }, third)).toBe(false);
        expect(isTarget({ target: null }, third)).toBe(false);
        expect(targetOf({ target: '0' })).toBeNull();
    });
});

describe('the packs beside each other', () => {
    it('says how much cheaper the best one is', () => {
        expect(cheaperElsewhere(packs, small)).toBe(17);
        expect(cheaperElsewhere(packs, big)).toBe(0);
    });

    it('names a smaller pack only when there is one', () => {
        expect(smallerPack(packs, big)).toBe(small);
        expect(smallerPack(packs, small)).toBeNull();
    });
});

it('shows a price per unit per item where the product reads so', () => {
    expect(perShownUnit(52.55, 350)).toBeCloseTo(18.3925);
    expect(perShownUnit(52.55, null)).toBe(52.55);
});

it('writes money, with more decimals for a rate under one', () => {
    expect(money(1234.5, 'EUR')).toBe('€1,234.50');
    expect(money(0.0312, 'EUR', true)).toBe('€0.0312');
    expect(money(0.0312, 'EUR')).toBe('€0.03');
    expect(money(null, 'EUR')).toBe('—');
});
