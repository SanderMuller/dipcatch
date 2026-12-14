import { browser } from 'wxt/browser';
import type { ErrorCode } from '../api/types';

/** Any key in `_locales/en/messages.json`, as WXT generates them. */
type MessageKey = Extract<Parameters<typeof browser.i18n.getMessage>[0], string>;

/** For keys built at run time, which the generated type cannot know. */
const lookup = (key: string, substitutions: string[] = []): string =>
    (browser.i18n.getMessage as (key: string, substitutions?: string[]) => string)(key, substitutions);

/** The language the UI is in, as a `lang` attribute value. */
export function uiLocale(): string {
    return lookup('@@ui_locale').replace('_', '-');
}

/**
 * A message from `_locales`, in the browser's language. Falls back to the
 * key, so a missing message shows up as itself instead of an empty line.
 */
export function t(key: MessageKey, substitutions: string[] = []): string {
    const message = lookup(key, substitutions);

    return message === '' ? key : message;
}

/**
 * The popup's own words for an error code. The server's English message is
 * only the fallback for a code this build does not know yet.
 */
export function errorText(code: ErrorCode | string, fallback: string): string {
    const message = lookup(`error_${code}`);

    return message === '' ? fallback : message;
}

export function formatPrice(price: string | null, currency: string | null): string | null {
    if (price === null || currency === null) {
        return null;
    }

    const amount = Number(price);

    if (Number.isNaN(amount)) {
        return null;
    }

    try {
        return new Intl.NumberFormat(browser.i18n.getUILanguage(), { style: 'currency', currency }).format(amount);
    } catch {
        return `${currency} ${price}`;
    }
}

export function formatAmount(amount: { quantity: number; unit: string } | null): string {
    if (amount === null) {
        return '?';
    }

    const quantity = Number.isInteger(amount.quantity) ? String(amount.quantity) : amount.quantity.toFixed(1);

    return amount.unit === 'piece' ? `${quantity} ×` : `${quantity} ${amount.unit}`;
}
