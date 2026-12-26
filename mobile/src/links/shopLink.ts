/** The first web address in a text. Shops often put the product name before it. */
export function firstLink(text: string): string | null {
    const link = /https?:\/\/[^\s<>"“”]+/i.exec(text)?.[0].replace(/[.,;:!?'’*]+$/, '');

    if (link === undefined) {
        return null;
    }

    return link.includes('(') ? link : link.replace(/\)+$/, '');
}

/** What somebody typed or pasted as a link, also without `https://`. Null for a product name. */
export function typedLink(text: string): string | null {
    const typed = text.trim();

    return firstLink(typed) ?? (/^[\w-]+(\.[\w-]+)+\/\S+$/.test(typed) ? `https://${typed}` : null);
}

export function hostOf(url: string): string | null {
    return /^https?:\/\/(?:[^/?#@]*@)?(?:www\.)?([^/?#:]+)/i.exec(url)?.[1]?.toLowerCase() ?? null;
}
