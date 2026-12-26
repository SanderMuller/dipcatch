/** The answers of `/api/mobile/v1`. The server owns the shapes: `App\Http\Mobile\MobilePresenter`. */

export type BillingKind =
    | 'free'
    | 'account_trial'
    | 'website'
    | 'play'
    | 'play_grace'
    | 'play_on_hold'
    | 'play_paused'
    | 'comped'
    | 'blocked';

export interface Billing {
    can_buy: boolean;
    product: string | null;
    base_plans: Record<string, string> | string[] | null;
    play_account_id: string | null;
    trial_days: number | null;
    manage_in_play: boolean;
    status: { kind: BillingKind; date: string | null; renews: boolean };
}

export interface HistoryRange {
    key: string;
    label: string;
    available: boolean;
}

export interface Account {
    name: string;
    email: string;
    timezone: string | null;
    plan: 'free' | 'pro';
    store_alerts: boolean;
    limits: { products_used: number; products_max: number | null; shops_per_product: number | null };
    history_ranges: HistoryRange[];
    billing: Billing;
}
