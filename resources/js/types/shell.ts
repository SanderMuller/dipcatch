/** What `HandleInertiaRequests`, `ShareAppShell` and `ShellPresenter` send with every page. */

export type AuthUser = {
    name: string;
    email: string;
    initials: string;
    isAdmin: boolean;
    isPro: boolean;
    canUpgrade: boolean;
    needsTimezone: boolean;
};

export type ProPitch = {
    canBuy: boolean;
    offersTrial: boolean;
    buttonLabel: string;
};

export type AiFeature = {
    value: string;
    label: string;
    does: string[];
};

export type AlertItem = {
    id: string;
    unread: boolean;
    ago: string | null;
    hasProduct: boolean;
    image: string | null;
    title: string;
    body: string | null;
    url: string | null;
    host: string | null;
    price: string | null;
    pack: string | null;
    unitFigure: string | null;
    leadsWithUnit: boolean;
    change: string | null;
    target: string | null;
    betterValue: string | null;
    bundleLabel: string | null;
    regularPrice: string | null;
    alsoCheck: string | null;
};

export type Bell = {
    unreadCount: number;
    items: AlertItem[];
};

export type ListMenuItem = {
    id: string;
    title: string;
    image: string | null;
    detail: string;
    listedAt: number;
};

export type ShoppingMenu = {
    listedCount: number;
    openCount: number;
    crossedIds: string[];
    items: ListMenuItem[];
};

/** Only pages of the signed-in app have the parts after `auth`. */
export type SharedProps = {
    appName: string;
    csrfToken: string;
    auth: { user: AuthUser | null };
    title?: string;
    proPitch?: ProPitch | null;
    aiOffer?: AiFeature[] | null;
    bell?: Bell;
    shoppingMenu?: ShoppingMenu;
    affiliateShops?: string[];
};
