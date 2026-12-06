/**
 * Find the shop's add-to-cart button, or decide there is no clear one.
 *
 * A missing DipCatch button is better than a wrong one, so the best
 * candidate needs a high score and a clear lead.
 */

const CART_TEXT = /(in( de| het)? )?(winkel(wagen|mand|tas)|mandje)|toevoegen|add to (cart|bag|basket)|bestel(len)?|koop nu|buy now/i;
const CART_ATTRIBUTE = /add[-_]?to[-_]?cart|addtocart|\bbuy\b/i;
const CART_FORM_ACTION = /cart|basket|winkelwagen|winkelmand/i;

const MIN_SCORE = 3;
const MIN_LEAD = 2;
const MIN_SIZE = 24;
const MAX_TOP = 3000;

interface CartCandidate {
    element: HTMLElement;
    score: number;
}

function accessibleText(element: HTMLElement): string {
    const label = element.getAttribute('aria-label') ?? '';
    const value = element instanceof HTMLInputElement ? element.value : '';

    return `${label} ${value} ${element.textContent ?? ''}`.replace(/\s+/g, ' ').trim();
}

function attributeText(element: HTMLElement): string {
    const parts = [element.getAttribute('name'), element.id, element.getAttribute('class')];

    for (const attribute of Array.from(element.attributes)) {
        if (attribute.name.startsWith('data-')) {
            parts.push(attribute.name, attribute.value);
        }
    }

    return parts.filter((part): part is string => typeof part === 'string').join(' ');
}

export function scoreCandidate(element: HTMLElement): number {
    let score = 0;

    if (CART_TEXT.test(accessibleText(element))) {
        score += 3;
    }

    if (CART_ATTRIBUTE.test(attributeText(element))) {
        score += 2;
    }

    const form = element.closest('form');

    if (form !== null && form.querySelector('input[type="number"], input[name*="qty" i], input[name*="quantity" i], select[name*="qty" i], select[name*="quantity" i]') !== null) {
        score += 1;
    }

    if (element.closest('header, nav, footer, [role="dialog"]') !== null) {
        score -= 5;
    }

    return score;
}

function candidates(doc: Document): HTMLElement[] {
    const found = new Set<HTMLElement>(Array.from(doc.querySelectorAll<HTMLElement>('button, input[type="submit"], a[role="button"]')));

    doc.querySelectorAll<HTMLFormElement>('form').forEach((form) => {
        if (CART_FORM_ACTION.test(form.getAttribute('action') ?? '')) {
            form.querySelectorAll<HTMLElement>('button, input[type="submit"], [role="button"]').forEach((element) => found.add(element));
        }
    });

    return [...found];
}

type Visibility = (element: HTMLElement) => DOMRect | null;

const visibleBox: Visibility = (element) => {
    const style = element.ownerDocument.defaultView?.getComputedStyle(element);

    if (style !== undefined && (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0)) {
        return null;
    }

    const box = element.getBoundingClientRect();

    return box.width === 0 && box.height === 0 ? null : box;
};

export function findAddToCart(doc: Document, boxOf: Visibility = visibleBox): HTMLElement | null {
    const scrollTop = doc.defaultView?.scrollY ?? 0;

    const ranked: CartCandidate[] = candidates(doc)
        .filter((element) => {
            const box = boxOf(element);

            return box !== null && box.width >= MIN_SIZE && box.height >= MIN_SIZE && box.top + scrollTop <= MAX_TOP;
        })
        .map((element) => ({ element, score: scoreCandidate(element) }))
        .sort((a, b) => b.score - a.score);

    const best = ranked[0];

    if (best === undefined || best.score < MIN_SCORE) {
        return null;
    }

    const runnerUp = ranked[1]?.score ?? Number.NEGATIVE_INFINITY;

    return best.score - runnerUp >= MIN_LEAD ? best.element : null;
}
