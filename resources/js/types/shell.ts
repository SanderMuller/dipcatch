import type { AiFeature, AuthUser, Bell, ProPitch, ShoppingMenu } from './generated';

/**
 * What `HandleInertiaRequests` and `ShareAppShell` send with every page.
 * Only pages of the signed-in app have the parts after `auth`.
 */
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
