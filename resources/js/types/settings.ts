/** What the controllers in `app/Http/Controllers/Settings` send. */

export type RegionalPreferences = {
    timezone: string;
    country: string;
    default_currency: string;
};

export type NotificationPreferences = {
    notify_via_email: boolean;
    notify_via_filament: boolean;
    notify_via_push: boolean;
};

export type FeatureSetting = {
    column: 'shop_checks' | 'auto_categories';
    label: string;
    does: string[];
    /** Whether the plan has it. */
    allowed: boolean;
    on: boolean;
};

export type HiddenShop = { host: string; label: string; favicon: string };

export type TwoFactorState = {
    enabled: boolean;
    /** Whether it only starts after a first code. */
    requiresConfirmation: boolean;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    added: string;
    lastUsed: string | null;
};
