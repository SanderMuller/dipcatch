import { ApiError } from '../src/api/errors';
import type { PagePreview, PageSummary, ProductSummary, ShopPreview } from '../src/api/types';
import type { MessageMap, MessageType } from '../src/shared/messages';
import type { Sender } from '../src/ui/flow';

export function product(overrides: Partial<ProductSummary> = {}): ProductSummary {
    return {
        id: 'p-1',
        title: 'Philips Airfryer XL',
        image_url: null,
        currency: 'EUR',
        cheapest_price: '119.00',
        shop_count: 2,
        url: 'https://dipcatch.test/app/products/p-1',
        next_steps_url: 'https://dipcatch.test/app/products/create?product=p-1&step=2',
        ...overrides,
    };
}

export function page(overrides: Partial<PageSummary> = {}): PageSummary {
    return {
        shop: 'shop.test',
        title: 'Philips Airfryer XL HD9270',
        image_url: null,
        price: '129.00',
        currency: 'EUR',
        variant_key: null,
        ...overrides,
    };
}

export function preview(kind: PagePreview['match']['kind'], products: ProductSummary[] = []): PagePreview {
    return {
        page: kind === 'tracked' ? null : page(),
        match: { kind, products },
        draft: kind === 'tracked' ? null : 'draft-new',
    };
}

export function shopPreview(overrides: Partial<ShopPreview> = {}): ShopPreview {
    return {
        page: page(),
        product: product(),
        notes: { variant_picked: false, pack_size: null, doubts_same_product: false, tracked_elsewhere: [] },
        draft: 'draft-shop',
        ...overrides,
    };
}

export function apiError(code: ApiError['code'], actions: string[] = [], details: Record<string, unknown> = {}): ApiError {
    return new ApiError(code, `server says ${code}`, 422, actions, details);
}

type Answers = { [T in MessageType]?: Array<MessageMap[T]['response'] | ApiError> };

/**
 * A sender that answers each message type from a queue whose last answer
 * repeats, and records calls.
 */
export function fakeSender(answers: Answers): Sender & { calls: Array<{ type: MessageType; payload: unknown }> } {
    const calls: Array<{ type: MessageType; payload: unknown }> = [];
    const queues = new Map(Object.entries(answers).map(([type, list]) => [type, [...(list as unknown[])]]));

    const sender = (async (type: MessageType, payload: unknown) => {
        calls.push({ type, payload });
        const queue = queues.get(type);
        const next = queue !== undefined && queue.length > 1 ? queue.shift() : queue?.[0];

        if (next === undefined) {
            throw new Error(`No answer for ${type}`);
        }

        if (next instanceof ApiError) {
            throw next;
        }

        return next;
    }) as Sender & { calls: typeof calls };

    sender.calls = calls;

    return sender;
}

export const signedIn = { signedIn: true, account: { name: 'Alex', plan: 'free', product_count: 1, max_products: 20, pricing_url: 'https://dipcatch.test/pricing', add_product_url: 'https://dipcatch.test/app/products/create?mode=manual' } };
