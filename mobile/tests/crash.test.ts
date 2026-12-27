import type { Breadcrumb, ErrorEvent } from '@sentry/react-native';
import { scrubBreadcrumb, scrubEvent, scrubText } from '../src/crash/scrub';

const jwt = `eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.${'a1B2'.repeat(60)}.${'c3-D_'.repeat(60)}`;
const pushToken = `dXyZ0123456789abcdefgh:APA91b${'Qw3_-'.repeat(27)}`;
const purchaseToken = `minodmcjbhpmgnoeldkfbpkc.AO-J1O${'zR4x'.repeat(30)}`;

describe('crash reports', () => {
    it('holds no token, e-mail address or query string, wherever it is', () => {
        const event = {
            type: undefined,
            event_id: 'e1',
            message: `GET https://dipcatch.eu/api/mobile/v1/search?q=melk failed for robin@example.com with Bearer ${jwt}`,
            exception: { values: [{ type: 'Error', value: `Cannot open eu.dipcatch.app://oauth?code=secret-code&state=secret-state` }] },
            request: { url: 'https://dipcatch.eu/oauth/token?x=secret', headers: { Authorization: `Bearer short` } },
            breadcrumbs: [
                { category: 'fetch', data: { method: 'POST', url: '/api/mobile/v1/billing?purchase=secret', status_code: 200 } },
                { category: 'console', message: `push ${pushToken}`, data: { arguments: [{ purchaseToken }] } },
            ],
            extra: { purchase_token: 'secret', nested: [{ refreshToken: 'secret', text: purchaseToken }] },
            contexts: { app: { app_version: '1.4.0' } },
            user: { id: 'installation-1', email: 'robin@example.com', username: 'robin', ip_address: '203.0.113.5' },
        } as unknown as ErrorEvent;

        const clean = scrubEvent(event);
        const text = JSON.stringify(clean);

        for (const secret of ['secret', 'melk', 'robin', 'example.com', '203.0.113.5', jwt, pushToken, purchaseToken, 'short', '?']) {
            expect(text).not.toContain(secret);
        }

        expect(clean).toMatchObject({
            event_id: 'e1',
            message: 'GET https://dipcatch.eu/api/mobile/v1/search failed for [removed] with Bearer [removed]',
            contexts: { app: { app_version: '1.4.0' } },
            breadcrumbs: [{ data: { method: 'POST', url: '/api/mobile/v1/billing', status_code: 200 } }, { category: 'console' }],
            user: { id: 'installation-1' },
        });
    });

    it('survives an object that holds itself', () => {
        const loop: Record<string, unknown> = {};
        loop.self = loop;

        expect(() => JSON.stringify(scrubBreadcrumb({ data: { loop } } as Breadcrumb))).not.toThrow();
    });

    it('leaves a normal text alone', () => {
        const text = 'TypeError: undefined is not a function at Screen (index.android.bundle:1:2345). Really? Yes.';

        expect(scrubText(text)).toBe(text);
    });
});
