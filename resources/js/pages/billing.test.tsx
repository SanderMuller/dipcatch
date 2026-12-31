import { router } from '@inertiajs/react';
import { act, fireEvent, screen, within } from '@testing-library/react';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import type { PlanComparisonData } from '@/types/billing';
import Billing from './billing';
import type { BillingData } from './billing';

const comparison: PlanComparisonData = {
    sections: [{ title: 'Alerts', rows: [
        { label: 'Target price per kilo', hint: 'Any shop.', free: true, pro: true, gain: null },
        { label: 'Public links', hint: 'Share a page.', free: false, pro: true, gain: 'Pro only' },
        { label: 'Price history', hint: 'Tells a real low.', free: '90 days', pro: '365 days', gain: '4× longer' },
    ] }],
    freePrice: '€0',
    price: '€4.99',
    yearlyPrice: '€39.00',
    trialDays: 14,
    checkoutUrl: '/billing/checkout',
    yearlyCheckoutUrl: '/billing/checkout/yearly',
};

const free: BillingData = {
    isPro: false,
    status: 'Free for 20 products at up to 4 shops each',
    notice: [],
    usage: { products: { count: 3, max: 20, usedPercent: 15, note: '17 places left' }, shops: 4, recheckHours: 24, historyDays: 90 },
    portalUrl: null,
    playUrl: null,
    comparison: null,
    notOnSale: false,
    aiHelp: null,
};

const show = (billing: Partial<BillingData>, checkoutDone = false): ReturnType<typeof renderOnPage> => renderOnPage(<Billing billing={{ ...free, ...billing }} checkoutDone={checkoutDone} />, {}, '/app/billing');

test('starts checkout with a form post that carries the token, monthly and yearly', () => {
    show({ comparison });

    const button = screen.getAllByRole('button', { name: 'Start 14-day trial' })[0] as HTMLButtonElement;
    expect(button.type).toBe('submit');
    expect(button.form?.getAttribute('action')).toBe('/billing/checkout');
    expect(button.form?.method.toLowerCase()).toBe('post');
    expect(new FormData(button.form ?? undefined).get('_token')).toBe('token');

    const yearly = screen.getAllByRole('button', { name: 'Or €39.00 a year after the trial' })[0] as HTMLButtonElement;
    expect(yearly.form?.getAttribute('action')).toBe('/billing/checkout/yearly');
    expect(screen.getByText('Start a 14-day trial, then €4.99 a month. Cancel any time.')).toBeDefined();
});

test('promises no trial to an account that gets none, and no yearly price that is not sold', () => {
    show({ comparison: { ...comparison, trialDays: null, yearlyPrice: null, yearlyCheckoutUrl: null } });

    expect(screen.getAllByRole('button', { name: 'Upgrade to Pro' })).toHaveLength(2);
    expect(document.body.textContent).not.toMatch(/trial|days free|a year/);
});

test('says of each row what a plan includes', () => {
    show({ comparison });

    const cells = (label: string): Array<string | null> => within(screen.getByRole('rowheader', { name: new RegExp(`^${label}`) }).closest('tr') as HTMLElement).getAllByRole('cell').map((cell) => cell.textContent);

    expect(cells('Target price per kilo')).toEqual(['Included', 'Included']);
    expect(cells('Public links')).toEqual(['Not included', 'IncludedPro only']);
    expect(cells('Price history')).toEqual(['90 days', '365 days4× longer']);
});

test('says that Pro is not on sale, and offers nothing', () => {
    show({ notOnSale: true });

    expect(screen.getByText('Pro is not on sale yet.')).toBeDefined();
    expect(screen.queryByText('Free and Pro, side by side')).toBeNull();
});

test.each([
    ['blocked', 'Pro is paused after a chargeback'],
    ['past-due', 'Your last payment did not go through'],
    ['play-paused', 'Your Google Play subscription is paused'],
    ['play-failed', 'Your Google Play payment failed'],
] as const)('explains a payment that is %s', (notice, heading) => {
    show({ notice: [notice], portalUrl: '/billing/portal' });

    expect(screen.getByText(heading)).toBeDefined();
    expect(screen.getByRole('link', { name: 'Manage subscription' }).getAttribute('href')).toBe('/billing/portal');
});

test('goes to Stripe and Google Play as other sites, the first also from a late payment', () => {
    const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);
    show({ isPro: true, notice: ['past-due'], portalUrl: '/billing/portal', playUrl: 'https://play.google.com/store/account/subscriptions' });
    const stay = (event: Event): void => {
        event.preventDefault();
    };
    window.addEventListener('click', stay);

    for (const [name, href] of [['Update payment details', '/billing/portal'], ['Manage subscription', '/billing/portal'], ['Manage in Google Play', 'https://play.google.com/store/account/subscriptions']] as const) {
        const link = screen.getByRole('link', { name });
        expect(link.getAttribute('href')).toBe(href);
        fireEvent.click(link);
    }

    window.removeEventListener('click', stay);
    expect(visit).not.toHaveBeenCalled();
});

test('shows how much of the plan is used', () => {
    show({ usage: { ...free.usage, products: { count: 24, max: 20, usedPercent: 100, note: 'Full. Pro holds up to 250.' }, shops: null } });

    const bar = screen.getByRole('progressbar', { name: 'Products' });
    expect([bar.getAttribute('aria-valuenow'), bar.getAttribute('aria-valuetext')]).toEqual(['20', '24 of 20']);
    expect(screen.getByText('Full. Pro holds up to 250.')).toBeDefined();
    expect(screen.getByText('No limit')).toBeDefined();
});

test('says which AI help is on', () => {
    show({ isPro: true, aiHelp: [{ label: 'Automatic categories', hint: 'New products filed for you.', on: true }, { label: 'Same-product check', hint: 'A warning.', on: false }] });

    expect(within(screen.getByRole('region', { name: 'AI help in your plan' })).getAllByRole('listitem').map((item) => item.textContent)).toEqual([
        'Automatic categoriesNew products filed for you.On',
        'Same-product checkA warning.Off',
    ]);
});

describe('after a checkout', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    test('asks every two seconds, and gives up after fifteen answers', () => {
        const reload = vi.spyOn(router, 'visit').mockImplementation((_, options) => {
            // Only a part of the visit and the page is read here.
            options?.onSuccess?.({} as never);
            options?.onFinish?.({} as never);
        });
        show({}, true);
        expect(within(screen.getByRole('status')).getByTestId('checkout-waiting')).toBeDefined();

        act(() => {
            vi.advanceTimersByTime(2000);
        });
        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0]?.[1]?.only).toEqual(['billing', 'auth', 'proPitch', 'aiOffer']);
        expect(screen.getByTestId('checkout-waiting')).toBeDefined();

        for (let poll = 2; poll <= 40; poll += 1) {
            act(() => {
                vi.advanceTimersByTime(2000);
            });
        }

        expect(reload).toHaveBeenCalledTimes(15);
        expect(within(screen.getByRole('status')).getByTestId('checkout-slow')).toBeDefined();
        expect(screen.queryByTestId('checkout-waiting')).toBeNull();
    });

    test('welcomes an account that is Pro, and asks no more', () => {
        const reload = vi.spyOn(router, 'visit').mockImplementation(() => undefined);
        show({ isPro: true }, true);

        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(within(screen.getByRole('status')).getByTestId('checkout-welcome')).toBeDefined();
        expect(reload).not.toHaveBeenCalled();
    });

    test('does not welcome an account that is paused after a chargeback', () => {
        show({ isPro: true, notice: ['blocked'] }, true);

        expect(screen.queryByTestId('checkout-welcome')).toBeNull();
    });

    test('says nothing about a checkout that was not', () => {
        show({ isPro: true });

        expect(screen.queryByRole('status')).toBeNull();
    });
});
