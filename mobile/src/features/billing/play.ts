import {
    ErrorCode,
    fetchProducts,
    getAvailablePurchases,
    initConnection,
    isUserCancelledError,
    purchaseErrorListener,
    purchaseUpdatedListener,
    requestPurchase,
    type Purchase,
} from 'expo-iap';
import type { Billing } from '../../api/types';

/**
 * Never finish, acknowledge or consume a purchase here: only the server may
 * say yes to it. Google refunds a purchase that nobody acknowledges, and that
 * is how a refused one is paid back.
 *
 * `initConnection()` keeps a connection that works, and makes one when it was lost.
 */

export interface Plan {
    period: 'monthly' | 'yearly';
    /** Google's own text, in the currency of the person. */
    price: string;
    product: string;
    offerToken: string;
}

const PERIODS = ['monthly', 'yearly'] as const;

/** The plans themselves, never an offer that Play Console holds on one. */
export async function plansFor({ product, base_plans: ids }: Billing): Promise<Plan[]> {
    if (product === null || ids === null || Array.isArray(ids)) {
        return [];
    }

    await initConnection();
    const found = (await fetchProducts({ skus: [product], type: 'subs' })) ?? [];
    const offers = found.flatMap((item) => (item.platform === 'android' && item.type === 'subs' ? item.subscriptionOffers : []));

    return PERIODS.flatMap((period) => {
        // The library gives the plan itself its own id, and an offer on it the id of that offer.
        const plan = offers.find(({ id, basePlanIdAndroid }) => basePlanIdAndroid === ids[period] && id === basePlanIdAndroid);
        const price = plan?.pricingPhasesAndroid?.pricingPhaseList.at(-1)?.formattedPrice;

        return plan?.offerTokenAndroid && price ? [{ period, price, product, offerToken: plan.offerTokenAndroid }] : [];
    });
}

/** Empty when nothing was bought: `listenToPlay()` hears why. */
export async function buyInPlay(plan: Plan, accountId: string): Promise<string[]> {
    await initConnection();
    const bought = await requestPurchase({
        type: 'subs',
        request: {
            google: {
                skus: [plan.product],
                subscriptionOffers: [{ sku: plan.product, offerToken: plan.offerToken }],
                obfuscatedAccountId: accountId,
            },
        },
    });

    return tokensOf([bought ?? []].flat());
}

/** Also what was bought on another phone. Without a subscription that Google suspended. */
export async function ownedInPlay(): Promise<string[]> {
    await initConnection();

    return tokensOf(await getAvailablePurchases());
}

function tokensOf(purchases: Purchase[]): string[] {
    return purchases.flatMap(({ purchaseToken }) => purchaseToken || []);
}

const NO_CONNECTION = new Set<string>([
    ErrorCode.NetworkError,
    ErrorCode.RemoteError,
    ErrorCode.ServiceDisconnected,
    ErrorCode.ServiceError,
    ErrorCode.ServiceTimeout,
]);

export type PlayFailure = 'cancelled' | 'no_connection' | 'failed';

export function playFailure(error: unknown): PlayFailure {
    if (isUserCancelledError(error)) {
        return 'cancelled';
    }

    return NO_CONNECTION.has((error as { code?: string }).code ?? '') ? 'no_connection' : 'failed';
}

/** Google also reports a purchase while no sheet is open: a payment in a shop that came through, for example. */
export function listenToPlay(onPurchase: (tokens: string[]) => void, onFailure: (failure: PlayFailure) => void): () => void {
    const purchases = purchaseUpdatedListener((purchase) => onPurchase(tokensOf([purchase])));
    const failures = purchaseErrorListener((error) => onFailure(playFailure(error)));

    return () => {
        purchases.remove();
        failures.remove();
    };
}
