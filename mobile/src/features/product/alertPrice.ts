import type { Language } from '../../i18n';

/**
 * A typed price as the API reads it: `€ 1.234,50` is `1234.50`. A comma and a
 * point both work for the cents. Only where three digits follow, the language
 * decides: `1.234` is a thousand in Dutch and `1,234` is one in English. Null
 * when it is not a price.
 */
export function parsePrice(typed: string, language: Language): string | null {
    const text = typed.replace(/[\s€$£]/g, '');
    const thousands = language === 'nl' ? '.' : ',';

    if (new RegExp(`^[1-9]\\d{0,2}(\\${thousands}\\d{3})+$`).test(text)) {
        return text.replaceAll(thousands, '');
    }

    const cents = Math.max(text.lastIndexOf(','), text.lastIndexOf('.'));
    const whole = cents === -1 ? text : text.slice(0, cents);
    const hasThousands = /^\d{1,3}([.,]\d{3})+$/.test(whole);
    const price = `${hasThousands ? whole.replace(/[.,]/g, '') : whole}${cents === -1 ? '' : `.${text.slice(cents + 1)}`}`;

    return /^\d+(\.\d+)?$/.test(price) && Number(price) > 0 ? price : null;
}

/** The target that is set, as somebody would type it. */
export function shownPrice(target: string | null, language: Language): string {
    if (target === null) {
        return '';
    }

    return new Intl.NumberFormat(language, { minimumFractionDigits: 2, maximumFractionDigits: 4, useGrouping: false }).format(Number(target));
}
