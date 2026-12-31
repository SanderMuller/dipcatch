import type { PackChoice } from '@/types/alert';

/**
 * The arithmetic between the price of a pack and the price per unit that the
 * alert is stored as. The server works a percentage or an amount out again on
 * save (`App\Http\Web\SubmittedAlert`), and that is what it stores.
 */

/** How the price on the "My own price" row is set. */
export type AlertHelper = 'price' | 'percent' | 'amount';

export type TargetChoice = {
    /** The target per unit, as it is stored. Null for no target. */
    target: string | null;
    packShopId: string | null;
    helper: AlertHelper;
    /** What is in the box on the "My own price" row, as typed. */
    typed: string;
};

export type Level = { name: string; unit: number };

/** A level that is less than this much from one already listed is the same level twice. */
const SAME_LEVEL = 0.02;

/** A low this close to today's best would alert on the next check. */
const BELOW_TODAY = 0.99;

export function money(value: number | null, currency: string, perUnit = false): string {
    if (value === null || ! Number.isFinite(value)) {
        return '—';
    }

    return new Intl.NumberFormat('en', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
        maximumFractionDigits: perUnit && value < 1 ? 4 : 2,
    }).format(value);
}

export function currencySymbol(currency: string): string {
    return currency === 'EUR' ? '€' : currency;
}

/** A typed amount, with a decimal point or a decimal comma. Null for anything else. */
export function parseAmount(text: string): number | null {
    const amount = text.trim().replace(',', '.');

    return /^(?:\d+\.?\d*|\.\d+)$/.test(amount) ? Number(amount) : null;
}

/** A price per unit as it is shown: per item where the product reads so. */
export function perShownUnit(value: number, itemSize: number | null): number {
    return itemSize === null ? value : value * itemSize / 1000;
}

/**
 * Down to the four decimals that are stored, so a target never ends up above
 * the price it was set from. Through `toFixed`, because 0.57 × 10000 is
 * 5699.999… in floating point.
 */
export function floorToStored(value: number): number {
    return Math.floor(Number((value * 10000).toFixed(6))) / 10000;
}

export function targetOf(choice: Pick<TargetChoice, 'target'>): number | null {
    const value = choice.target === null ? null : parseAmount(choice.target);

    return value === null || value <= 0 ? null : value;
}

function stored(value: number | null): string | null {
    const floored = value === null ? 0 : floorToStored(value);

    return floored <= 0 ? null : String(floored);
}

/** The chosen pack; the best value until one is picked. */
export function chosenPack(packs: readonly PackChoice[], shopId: string | null): PackChoice | undefined {
    return packs.find((pack) => pack.shopId === shopId) ?? packs[0];
}

/** The box shows the target as a price for the chosen pack, unless it holds a percentage or an amount. */
function withPriceTyped(choice: TargetChoice, packs: readonly PackChoice[]): TargetChoice {
    const pack = chosenPack(packs, choice.packShopId);
    const target = targetOf(choice);

    if (choice.helper !== 'price') {
        return choice;
    }

    return { ...choice, typed: pack === undefined || target === null ? '' : (target * pack.perPack).toFixed(2) };
}

export function startChoice(target: string | null, packShopId: string | null, packs: readonly PackChoice[]): TargetChoice {
    return withPriceTyped({ target, packShopId, helper: 'price', typed: '' }, packs);
}

/** Another pack keeps the target. Only an amount off a pack's price depends on which pack it is. */
export function choosePack(choice: TargetChoice, packs: readonly PackChoice[], shopId: string): TargetChoice {
    const chosen = { ...choice, packShopId: shopId };

    return choice.helper === 'amount' ? typeOwnPrice(chosen, packs, choice.typed) : withPriceTyped(chosen, packs);
}

/** A level or the suggestion sets the target itself: the box goes back to a price for the pack. */
export function pickTarget(choice: TargetChoice, packs: readonly PackChoice[], target: string | number | null): TargetChoice {
    return withPriceTyped({ ...choice, target: typeof target === 'string' ? target : stored(target), helper: 'price' }, packs);
}

export function switchHelper(choice: TargetChoice, packs: readonly PackChoice[], helper: AlertHelper): TargetChoice {
    return withPriceTyped({ ...choice, helper, typed: '' }, packs);
}

export function typeOwnPrice(choice: TargetChoice, packs: readonly PackChoice[], typed: string): TargetChoice {
    const next = { ...choice, typed };

    return { ...next, target: ownPriceError(next, packs) === null ? stored(ownTarget(next, packs)) : null };
}

/** What is typed, as a price per unit. */
function ownTarget({ helper, typed, packShopId }: TargetChoice, packs: readonly PackChoice[]): number | null {
    const value = parseAmount(typed);
    const pack = chosenPack(packs, packShopId);
    const best = bestUnitPrice(packs);

    if (value === null || pack === undefined) {
        return null;
    }

    if (helper === 'percent') {
        return best === null ? null : best * (1 - value / 100);
    }

    if (helper === 'amount') {
        return pack.price === null ? null : (pack.price - value) / pack.perPack;
    }

    return value / pack.perPack;
}

/** Null while the box is empty: that is no target, not a mistake. */
export function ownPriceError({ helper, typed, packShopId }: TargetChoice, packs: readonly PackChoice[]): string | null {
    if (typed.trim() === '') {
        return null;
    }

    const value = parseAmount(typed);

    if (helper === 'percent') {
        return value === null || value <= 0 || value >= 100 ? 'Enter a percentage between 0 and 100.' : null;
    }

    if (helper === 'amount') {
        const price = chosenPack(packs, packShopId)?.price ?? null;

        return value === null || value <= 0 || price === null || value >= price ? 'Enter less than today’s price for your pack.' : null;
    }

    return value === null || value <= 0 ? 'Enter a price, such as 5.50.' : null;
}

export function bestUnitPrice(packs: readonly PackChoice[]): number | null {
    return packs[0]?.unitPrice ?? null;
}

/** The low on the chart, only where it is below today's best. */
export function chartLow(packs: readonly PackChoice[], history: { lowest: number } | null): number | null {
    return history === null || history.lowest >= (bestUnitPrice(packs) ?? 0) * BELOW_TODAY ? null : history.lowest;
}

/** Prices to pick from, the easiest to reach first. */
export function levels(packs: readonly PackChoice[], history: { lowest: number } | null): Level[] {
    const best = bestUnitPrice(packs);

    if (best === null) {
        return [];
    }

    const low = chartLow(packs, history);
    const candidates: Level[] = [
        { name: '10% under today’s best', unit: best * 0.9 },
        { name: '20% under today’s best', unit: best * 0.8 },
        ...(low === null
            ? [{ name: '30% under today’s best', unit: best * 0.7 }]
            : [{ name: 'Back at the low on the chart', unit: low }, { name: 'Under the low on the chart', unit: low * 0.95 }]),
    ];
    const kept: Level[] = [];

    for (const level of candidates.sort((a, b) => b.unit - a.unit)) {
        if (kept.every((other) => Math.abs(other.unit - level.unit) / other.unit > SAME_LEVEL)) {
            kept.push(level);
        }
    }

    return kept;
}

/** Whether the target is this price, at the precision it is stored in. */
export function isTarget(choice: Pick<TargetChoice, 'target'>, unit: number): boolean {
    const target = targetOf(choice);

    return target !== null && Math.abs(target - floorToStored(unit)) < 0.00005;
}

/** How much cheaper per unit the best pack is than the chosen one, in whole percents. */
export function cheaperElsewhere(packs: readonly PackChoice[], chosen: PackChoice): number {
    const best = bestUnitPrice(packs);

    if (best === null || chosen.unitPrice === null || chosen.unitPrice <= best) {
        return 0;
    }

    return Math.round((1 - best / chosen.unitPrice) * 100);
}

/** The smallest pack, where it is smaller than the chosen one: it alerts at a far lower price. */
export function smallerPack(packs: readonly PackChoice[], chosen: PackChoice): PackChoice | null {
    const smallest = packs.reduce((least, pack) => pack.perPack < least.perPack ? pack : least, chosen);

    return smallest.perPack < chosen.perPack ? smallest : null;
}
