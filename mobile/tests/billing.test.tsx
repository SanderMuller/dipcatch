import { act, screen, userEvent, waitFor } from '@testing-library/react-native';
import { getAvailablePurchases, requestPurchase } from 'expo-iap';
import { router } from 'expo-router';
import { renderRouter } from 'expo-router/testing-library';
import { Alert, Linking } from 'react-native';
import type { Billing } from '../src/api/types';
import { queryClient } from '../src/api/queryClient';
import { endSession, sessionNumber } from '../src/auth/session';
import { keepBilling } from '../src/features/account/useAccount';
import { sendOwnedAgain } from '../src/features/billing/purchases';
import { en } from '../src/i18n/en';
import { nl } from '../src/i18n/nl';
import { account, answer, emptyPhone, play, playOffer, playPurchase, refusal, sentTo, serve, signedIn } from './phone';

const forSale = {
    ...account.billing,
    can_buy: true,
    product: 'pro',
    base_plans: { monthly: 'monthly', yearly: 'yearly' },
    play_account_id: 'account-1',
} as Billing;

const hasPro = {
    ...forSale,
    can_buy: false,
    manage_in_play: true,
    status: { kind: 'play', date: '2030-02-10T12:00:00Z', renews: true },
} as Billing;

const PURCHASES = 'billing/play/purchases';

/** The account on the server. A test changes it when a purchase or a trial does. */
let billing: Billing;

function serveAccount(replies: Parameters<typeof serve>[0] = {}): void {
    serve({
        'GET me': () => answer(200, { ...account, plan: billing.can_buy ? 'free' : 'pro', billing }),
        [`POST ${PURCHASES}`]: () => {
            billing = hasPro;

            return answer(200, { result: 'pro', message: 'Pro is on.', billing });
        },
        ...replies,
    });
}

async function open(url = '/pro'): Promise<void> {
    await renderRouter('./src/app', { initialUrl: url });
}

function sheetGives(...tokens: string[]): void {
    jest.mocked(requestPurchase).mockImplementationOnce(async () => {
        play.owned = tokens.map(playPurchase);

        return play.owned as never;
    });
}

/** The library answers an error with an empty result, and tells the reason to its listener. */
function sheetFails(code: string): void {
    jest.mocked(requestPurchase).mockImplementationOnce(async () => {
        play.failed.forEach((listener) => listener({ code }));

        return [];
    });
}

async function pressMonthly(): Promise<void> {
    await userEvent.press(await screen.findByRole('button', { name: 'Get Pro for €4.99 a month' }));
}

beforeEach(() => {
    emptyPhone();
    signedIn();
    billing = forSale;
    play.offers = [playOffer('monthly', '€4.99'), playOffer('yearly', '€39.00')];
    jest.spyOn(Alert, 'alert').mockImplementation();
});

describe('what Pro says', () => {
    it.each<[Partial<Billing['status']>, string]>([
        [{ kind: 'account_trial', date: '2030-01-20T12:00:00Z' }, 'Trial ends Jan 20, 2030. You can get Pro after that.'],
        [{ kind: 'play', date: '2030-02-10T12:00:00Z', renews: true }, 'You have Pro through Google Play. Renews on Feb 10, 2030.'],
        [{ kind: 'play', date: '2030-02-10T12:00:00Z' }, 'You have Pro through Google Play. Ends on Feb 10, 2030.'],
        [{ kind: 'play_grace' }, 'Google Play could not take the payment.'],
        [{ kind: 'play_paused' }, 'Your Google Play subscription is paused. Resume it in Google Play to get Pro back.'],
        [{ kind: 'play_on_hold' }, 'Your Google Play payment failed. Fix it in Google Play to get Pro back.'],
        [{ kind: 'website' }, 'Your subscription is managed on the website.'],
        [{ kind: 'comped' }, 'Pro is on us, so there is nothing to pay.'],
        [{ kind: 'blocked' }, 'This account is on hold. Contact support.'],
    ])('explains %j and sells nothing', async (status, text) => {
        billing = { ...forSale, can_buy: false, status: { date: null, renews: false, ...status } as Billing['status'] };
        serveAccount();
        await open();

        expect(await screen.findByText(text)).toBeOnTheScreen();
        expect(screen.queryByText(/€|Get Pro for|Try Pro/)).toBeNull();
        expect(screen.queryByRole('button', { name: /Google Play/ })).toBeNull();
    });

    it.each([
        ['website', 'Manage in Google Play'],
        ['play_on_hold', 'Fix in Google Play'],
    ])('opens Google Play for everybody whom Google charges, also with %s', async (kind, label) => {
        billing = { ...hasPro, status: { kind, date: null, renews: false } as Billing['status'] };
        serveAccount();
        const link = jest.spyOn(Linking, 'openURL').mockResolvedValue(undefined);
        await open();

        await userEvent.press(await screen.findByRole('button', { name: label }));

        expect(link).toHaveBeenCalledWith('https://play.google.com/store/account/subscriptions?sku=pro&package=eu.dipcatch.app');
    });

    it('is one tap from the account', async () => {
        serveAccount();
        await open('/account');
        await userEvent.press(await screen.findByRole('button', { name: 'See what Pro adds' }));
        expect(await screen.findByText('Track up to 250 products')).toBeOnTheScreen();
    });

    it('is not on the account while nothing is for sale', async () => {
        serve({});
        await open('/account');
        await screen.findByRole('button', { name: 'Privacy' });
        expect(screen.queryByRole('button', { name: 'See what Pro adds' })).toBeNull();
    });
});

describe('buying', () => {
    it('sells both plans at the price of Google, and never an extra offer', async () => {
        play.offers = [playOffer('monthly', '€9.99', 'welcome'), ...play.offers, playOffer('other', '€1.00')];
        serveAccount();
        sheetGives('token-1');
        await open();

        expect(await screen.findByRole('button', { name: 'Get Pro for €39.00 a year' })).toBeOnTheScreen();
        expect(screen.queryByText(/€0\.99|€9\.99|€1\.00/)).toBeNull();
        await pressMonthly();

        expect(await screen.findByText(/Renews on Feb 10, 2030/)).toBeOnTheScreen();
        expect(requestPurchase).toHaveBeenCalledWith({
            type: 'subs',
            request: {
                google: { skus: ['pro'], subscriptionOffers: [{ sku: 'pro', offerToken: 'offer-monthly' }], obfuscatedAccountId: 'account-1' },
            },
        });
        expect(sentTo('POST', PURCHASES)).toEqual([{ purchase_token: 'token-1', recovery: false }]);
        expect(Alert.alert).toHaveBeenCalledTimes(1);
        expect(Alert.alert).toHaveBeenCalledWith('DipCatch Pro', 'Pro is on.');
        expect(screen.queryByRole('button', { name: /Get Pro for/ })).toBeNull();
    });

    it('says nothing when somebody closes the sheet', async () => {
        serveAccount();
        sheetFails('user-cancelled');
        await open();

        await pressMonthly();

        await waitFor(() => expect(screen.getByRole('button', { name: 'Get Pro for €4.99 a month' })).toBeEnabled());
        expect(Alert.alert).not.toHaveBeenCalled();
        expect(sentTo('POST', PURCHASES)).toEqual([]);
    });

    it('says once that the purchase failed, also when Google reports it twice', async () => {
        serveAccount();
        jest.mocked(requestPurchase).mockImplementationOnce(async () => {
            const error = Object.assign(new Error('Offline'), { code: 'network-error' });
            play.failed.forEach((listener) => listener(error));

            throw error;
        });
        await open();

        await pressMonthly();

        await waitFor(() => expect(screen.getByRole('button', { name: 'Get Pro for €4.99 a month' })).toBeEnabled());
        expect(jest.mocked(Alert.alert).mock.calls).toEqual([
            ['That did not work', 'Google Play cannot be reached. Check your internet and try again.'],
        ]);
    });

    it('says why the purchase failed when only the listener hears it', async () => {
        serveAccount();
        sheetFails('item-unavailable');
        await open();

        await pressMonthly();

        await waitFor(() =>
            expect(Alert.alert).toHaveBeenCalledWith(
                'That did not work',
                'Google Play did not complete the purchase. If you did pay, Pro starts by itself.',
            ),
        );
    });

    it('tells about a pending payment once', async () => {
        serveAccount({
            [`POST ${PURCHASES}`]: () => {
                const isFirst = sentTo('POST', PURCHASES).length === 1;

                return answer(200, { result: 'pending', message: isFirst ? 'Still processing.' : null, billing: forSale });
            },
        });
        sheetGives('token-1');
        await open();

        await pressMonthly();

        await waitFor(() => expect(Alert.alert).toHaveBeenCalledWith('DipCatch Pro', 'Still processing.'));
        await waitFor(() => expect(sentTo('POST', PURCHASES).at(-1)).toEqual({ purchase_token: 'token-1', recovery: true }));
        expect(Alert.alert).toHaveBeenCalledTimes(1);
    });

    it('tells why DipCatch refused a purchase, and leaves it alone after that', async () => {
        serveAccount({
            [`POST ${PURCHASES}`]: () => {
                billing = { ...hasPro, status: { kind: 'website', date: null, renews: false } };

                return refusal(422, 'purchase_refused', 'You already have Pro.');
            },
        });
        sheetGives('token-1');
        await open();

        await pressMonthly();
        await waitFor(() => expect(Alert.alert).toHaveBeenCalledWith('DipCatch Pro', 'You already have Pro.'));
        expect(await screen.findByText('Your subscription is managed on the website.')).toBeOnTheScreen();
        jest.mocked(getAvailablePurchases).mockClear();
        await act(async () => sendOwnedAgain());

        await waitFor(() => expect(getAvailablePurchases).toHaveBeenCalled());
        expect(sentTo('POST', PURCHASES)).toHaveLength(1);
        expect(Alert.alert).toHaveBeenCalledTimes(1);
    });

    it('takes a purchase that only the listener of Google reports', async () => {
        serveAccount();
        jest.mocked(requestPurchase).mockImplementationOnce(async () => {
            play.purchased.forEach((listener) => listener(playPurchase('token-1')));

            return [];
        });
        await open();

        await pressMonthly();

        await waitFor(() => expect(sentTo('POST', PURCHASES)).toEqual([{ purchase_token: 'token-1', recovery: false }]));
    });

    it('tells the reason again to somebody who tries again', async () => {
        serveAccount({ [`POST ${PURCHASES}`]: () => refusal(422, 'purchase_refused', 'This belongs to another account.') });
        await open();

        for (const times of [1, 2]) {
            sheetGives('token-1');
            await pressMonthly();
            await waitFor(() => expect(Alert.alert).toHaveBeenCalledTimes(times));
            await waitFor(() => expect(screen.getByRole('button', { name: 'Get Pro for €4.99 a month' })).toBeEnabled());
        }
    });

    it.each([
        ['silent', null],
        ['first with the news', 'Pro is on.'],
    ])('says once that Pro is on when a recovery round was %s', async (_what, news) => {
        serveAccount({
            [`POST ${PURCHASES}`]: (init: RequestInit) => {
                billing = hasPro;
                const { recovery } = JSON.parse(String(init.body)) as { recovery: boolean };

                return answer(200, { result: 'pro', message: recovery ? news : 'Pro is on.', billing });
            },
        });
        let close: (purchases: never) => void = () => {};
        jest.mocked(requestPurchase).mockImplementationOnce(() => new Promise((resolve) => (close = resolve as typeof close)));
        await open();
        await pressMonthly();
        await waitFor(() => expect(requestPurchase).toHaveBeenCalled());

        play.owned = [playPurchase('token-1')];
        await act(async () => sendOwnedAgain());
        await waitFor(() => expect(sentTo('POST', PURCHASES)).toEqual([{ purchase_token: 'token-1', recovery: true }]));
        await act(async () => close(play.owned as never));

        await waitFor(() => expect(sentTo('POST', PURCHASES)).toHaveLength(2));
        await waitFor(() => expect(Alert.alert).toHaveBeenCalledTimes(1));
        expect(Alert.alert).toHaveBeenCalledWith('DipCatch Pro', 'Pro is on.');
    });

    it('opens no sheet while a purchase from before turns out to give Pro', async () => {
        let reply: (response: Response) => void = () => {};
        serveAccount({ [`POST ${PURCHASES}`]: () => new Promise<Response>((resolve) => (reply = resolve)) });
        await open();
        await screen.findByRole('button', { name: 'Get Pro for €4.99 a month' });
        play.owned = [playPurchase('token-1')];
        await act(async () => sendOwnedAgain());
        await waitFor(() => expect(sentTo('POST', PURCHASES)).toHaveLength(1));

        await pressMonthly();
        billing = hasPro;
        await act(async () => reply(answer(200, { result: 'pro', message: null, billing })));

        expect(await screen.findByText(/Renews on Feb 10, 2030/)).toBeOnTheScreen();
        expect(requestPurchase).not.toHaveBeenCalled();
    });

    it('waits a moment for the reason, and sells nothing else until then', async () => {
        serveAccount();
        jest.mocked(requestPurchase).mockImplementationOnce(async () => {
            setTimeout(() => play.failed.forEach((listener) => listener({ code: 'network-error' })), 500);

            return [];
        });
        await open();
        await pressMonthly();
        await waitFor(() => expect(requestPurchase).toHaveBeenCalled());
        expect(screen.getByRole('button', { name: 'Get Pro for €39.00 a year' })).toBeDisabled();

        await act(async () => jest.advanceTimersByTimeAsync(600));

        expect(Alert.alert).toHaveBeenCalledWith('That did not work', 'Google Play cannot be reached. Check your internet and try again.');
    });

    it('goes on when only the listener answers and the call never ends', async () => {
        serveAccount();
        jest.mocked(requestPurchase).mockImplementationOnce(() => new Promise(() => undefined));
        await open();
        await pressMonthly();

        await waitFor(() => expect(requestPurchase).toHaveBeenCalled());
        await act(async () => play.purchased.forEach((listener) => listener(playPurchase('token-1'))));

        await waitFor(() => expect(Alert.alert).toHaveBeenCalledWith('DipCatch Pro', 'Pro is on.'));
    });

    it('does not sell to an account that got Pro elsewhere since the screen opened', async () => {
        serveAccount();
        await open();
        await screen.findByRole('button', { name: 'Get Pro for €4.99 a month' });
        billing = { ...hasPro, manage_in_play: false, status: { kind: 'comped', date: null, renews: false } };
        await act(async () => jest.advanceTimersByTime(31_000));

        await pressMonthly();

        expect(await screen.findByText('Pro is on us, so there is nothing to pay.')).toBeOnTheScreen();
        expect(requestPurchase).not.toHaveBeenCalled();
    });

    it('says nothing about a sheet of an account that signed out', async () => {
        serveAccount();
        let fail: (error: object) => void = () => {};
        jest.mocked(requestPurchase).mockImplementationOnce(() => new Promise((_resolve, reject) => (fail = reject)));
        await open();
        await pressMonthly();
        await waitFor(() => expect(requestPurchase).toHaveBeenCalled());

        await act(async () => endSession({ byServer: false }));
        await act(async () => fail({ code: 'network-error' }));

        expect(Alert.alert).not.toHaveBeenCalled();
    });

    it('keeps a paid purchase that DipCatch could not check, and sends it again', async () => {
        let isDown = true;
        serveAccount({
            [`POST ${PURCHASES}`]: () => {
                if (isDown) {
                    return refusal(422, 'not_for_sale');
                }

                billing = hasPro;

                return answer(200, { result: 'pro', message: 'Pro is on.', billing });
            },
        });
        sheetGives('token-1');
        await open();

        await pressMonthly();
        await waitFor(() => expect(Alert.alert).toHaveBeenCalledWith('You do not have to pay again', expect.any(String)));

        isDown = false;
        await act(async () => sendOwnedAgain());

        expect(await screen.findByText(/Renews on Feb 10, 2030/)).toBeOnTheScreen();
        // Not as an old purchase: the person never heard the answer to it.
        expect(sentTo('POST', PURCHASES).at(-1)).toEqual({ purchase_token: 'token-1', recovery: false });
        expect(Alert.alert).toHaveBeenLastCalledWith('DipCatch Pro', 'Pro is on.');
    });
});

describe('purchases from before', () => {
    it('sends them at the start, from any screen, and is silent without news', async () => {
        play.owned = [playPurchase('token-1'), playPurchase('token-2')];
        serveAccount({
            [`POST ${PURCHASES}`]: (init: RequestInit) =>
                String(init.body).includes('token-1')
                    ? answer(200, { result: 'pro', message: null, billing: hasPro })
                    : refusal(422, 'purchase_refused', ''),
        });
        await open('/');

        await waitFor(() =>
            expect(sentTo('POST', PURCHASES)).toEqual([
                { purchase_token: 'token-1', recovery: true },
                { purchase_token: 'token-2', recovery: true },
            ]),
        );
        expect(Alert.alert).not.toHaveBeenCalled();
    });

    it('sends them again when the Pro screen opens', async () => {
        serveAccount();
        await open('/account');
        await waitFor(() => expect(getAvailablePurchases).toHaveBeenCalledTimes(1));

        play.owned = [playPurchase('token-1')];
        await userEvent.press(await screen.findByRole('button', { name: 'See what Pro adds' }));

        await waitFor(() => expect(sentTo('POST', PURCHASES)).toEqual([{ purchase_token: 'token-1', recovery: true }]));
    });

    it('does not give the plan of one account to the next', async () => {
        queryClient.setQueryData(['me'], { ...account, billing });

        await keepBilling(hasPro, sessionNumber() - 1);

        expect(queryClient.getQueryData(['me'])).toEqual({ ...account, billing });
    });

    it('sends a purchase that Google reports while no sheet is open', async () => {
        serveAccount();
        await open('/');
        await waitFor(() => expect(getAvailablePurchases).toHaveBeenCalledTimes(1));

        play.owned = [playPurchase('token-1')];
        await act(async () => play.purchased.forEach((listener) => listener(playPurchase('token-1'))));

        await waitFor(() => expect(Alert.alert).toHaveBeenCalledWith('DipCatch Pro', 'Pro is on.'));
    });

    it('shows Pro that started without news', async () => {
        serveAccount({
            [`POST ${PURCHASES}`]: () => {
                billing = hasPro;

                return answer(200, { result: 'pro', message: null, billing });
            },
        });
        await open();
        await screen.findByRole('button', { name: 'Get Pro for €4.99 a month' });

        play.owned = [playPurchase('token-1')];
        await act(async () => play.purchased.forEach((listener) => listener(playPurchase('token-1'))));

        expect(await screen.findByText(/Renews on Feb 10, 2030/)).toBeOnTheScreen();
        expect(Alert.alert).not.toHaveBeenCalled();
    });

    it('sends the others when one fails, and one that was bought while an old one waited', async () => {
        play.owned = [playPurchase('token-1'), playPurchase('token-2')];
        let reply: (response: Response) => void = () => {};
        serveAccount({
            [`POST ${PURCHASES}`]: (init: RequestInit) =>
                String(init.body).includes('token-1')
                    ? new Promise<Response>((resolve) => (reply = resolve))
                    : answer(200, { result: 'none', message: null, billing }),
        });
        await open('/');
        await waitFor(() => expect(sentTo('POST', PURCHASES)).toHaveLength(1));

        play.owned = [...play.owned, playPurchase('token-3')];
        await act(async () => play.purchased.forEach((listener) => listener(playPurchase('token-3'))));
        await act(async () => reply(refusal(422, 'not_for_sale')));

        await waitFor(() => expect(sentTo('POST', PURCHASES)).toContainEqual({ purchase_token: 'token-2', recovery: true }));
        await act(async () => reply(refusal(422, 'not_for_sale')));
        await waitFor(() => expect(sentTo('POST', PURCHASES)).toContainEqual({ purchase_token: 'token-3', recovery: true }));
    });

    it('does not show the answer for an account that signed out', async () => {
        play.owned = [playPurchase('token-1')];
        let reply: (response: Response) => void = () => {};
        serveAccount({ [`POST ${PURCHASES}`]: () => new Promise<Response>((resolve) => (reply = resolve)) });
        await open('/');
        await waitFor(() => expect(sentTo('POST', PURCHASES)).toHaveLength(1));

        await act(async () => endSession({ byServer: false }));
        await act(async () => reply(answer(200, { result: 'pro', message: 'Pro is on.', billing: hasPro })));

        expect(Alert.alert).not.toHaveBeenCalled();
    });
});

describe('the trial', () => {
    beforeEach(() => {
        billing = { ...forSale, trial_days: 14 };
    });

    it('starts without Google Play, and shows no price', async () => {
        play.missing = true;
        serveAccount({
            'POST billing/trial': () => {
                billing = { ...forSale, can_buy: false, status: { kind: 'account_trial', date: '2030-01-20T12:00:00Z', renews: false } };

                return answer(200, { billing });
            },
        });
        await open();

        expect(await screen.findByText('Google Play is not available on this phone.')).toBeOnTheScreen();
        expect(screen.queryByText(/€|\d[.,]\d\d/)).toBeNull();
        await userEvent.press(screen.getByRole('button', { name: 'Try Pro free for 14 days' }));

        expect(await screen.findByText('Trial ends Jan 20, 2030. You can get Pro after that.')).toBeOnTheScreen();
        expect(requestPurchase).not.toHaveBeenCalled();
    });

    it('can start while the sale in Google Play is closed', async () => {
        billing = { ...account.billing, trial_days: 14 } as Billing;
        serveAccount();
        await open();

        expect(await screen.findByRole('button', { name: 'Try Pro free for 14 days' })).toBeEnabled();
        expect(screen.queryByText(/Google Play/)).toBeNull();
    });

    it('does not sell while it starts', async () => {
        serveAccount({ 'POST billing/trial': () => new Promise(() => undefined) as unknown as Response });
        await open();
        await screen.findByRole('button', { name: 'Get Pro for €4.99 a month' });

        await userEvent.press(screen.getByRole('button', { name: 'Try Pro free for 14 days' }));

        expect(screen.getByRole('button', { name: 'Get Pro for €4.99 a month' })).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Get Pro for €39.00 a year' })).toBeDisabled();
    });

    it('shows that it started when only the answer got lost', async () => {
        serveAccount({
            'POST billing/trial': () => {
                billing = { ...forSale, can_buy: false, status: { kind: 'account_trial', date: '2030-01-20T12:00:00Z', renews: false } };

                return answer(500);
            },
        });
        await open();

        await userEvent.press(await screen.findByRole('button', { name: 'Try Pro free for 14 days' }));

        expect(await screen.findByText('Trial ends Jan 20, 2030. You can get Pro after that.')).toBeOnTheScreen();
    });

    it('says why it did not start', async () => {
        serveAccount({ 'POST billing/trial': () => refusal(422, 'not_for_sale', 'You cannot get Pro in the app right now.') });
        await open();

        await userEvent.press(await screen.findByRole('button', { name: 'Try Pro free for 14 days' }));

        expect(await screen.findByText('You cannot get Pro in the app right now.')).toBeOnTheScreen();
    });
});

it('goes from a full plan to Pro and back to the page that did not fit', async () => {
    billing = { ...forSale, trial_days: 14 };
    let limits: object = account.limits;
    serveAccount({
        'GET me': () => answer(200, { ...account, billing, limits }),
        'POST pages/preview': () => refusal(422, 'plan_limit', 'Refused.'),
        'POST billing/trial': () => {
            billing = { ...forSale, can_buy: false, status: { kind: 'account_trial', date: null, renews: false } };
            limits = { ...account.limits, products_max: 250 };

            return answer(200, { billing });
        },
    });
    await open('/add');
    await userEvent.type(await screen.findByLabelText('Shop link or product name'), 'https://shop.example/beans');
    await userEvent.press(await screen.findByRole('button', { name: 'Continue' }));
    await screen.findByText('Your plan has room for 10 products, and you use them all.');

    await userEvent.press(screen.getByRole('button', { name: 'See what Pro adds' }));
    await userEvent.press(await screen.findByRole('button', { name: 'Try Pro free for 14 days' }));
    await screen.findByText(/^Trial ends/);
    await act(async () => router.back());

    expect(await screen.findByText('Your plan has room for more now. Try again.')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'See what Pro adds' })).toBeNull();
    await userEvent.press(screen.getByRole('button', { name: 'Try again' }));
    await waitFor(() => expect(sentTo('POST', 'pages/preview')).toHaveLength(2));
});

it('finds the plans again once Google Play answers', async () => {
    play.missing = true;
    serveAccount();
    await open();
    await screen.findByText('Google Play is not available on this phone.');

    play.missing = false;
    await userEvent.press(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('button', { name: 'Get Pro for €4.99 a month' })).toBeOnTheScreen();
});

describe('the code of the app', () => {
    const { readdirSync, readFileSync } = jest.requireActual<{
        readdirSync: (path: string, options: { recursive: true }) => string[];
        readFileSync: (path: string, encoding: 'utf8') => string;
    }>('node:fs');
    const files = readdirSync('src', { recursive: true }).filter((file) => /\.tsx?$/.test(file));

    it('leaves saying yes to a purchase to the server, or Google could not pay back a refused one', () => {
        expect(files.length).toBeGreaterThan(50);

        expect(
            files.filter((file) => /finishTransaction|(acknowledge|consume)Purchase|useIAP|createPurchaseFlow/.test(readFileSync(`src/${file}`, 'utf8'))),
        ).toEqual([]);
    });

    it('holds no price of its own', () => {
        const prices = [...Object.values(en), ...Object.values(nl)].filter((text) => /[€$£]|\bEUR\b/.test(text));

        expect(prices).toEqual([]);
    });
});
