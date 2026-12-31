import { router } from '@inertiajs/react';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import Support from './support';

const types = [
    { value: 'feedback' as const, label: 'Share feedback', description: 'What works well.', needsShopUrl: false },
    { value: 'shop_request' as const, label: 'Request a shop', description: 'Send a product URL.', needsShopUrl: true },
    { value: 'shop_issue' as const, label: 'Report a shop problem', description: 'What went wrong.', needsShopUrl: true },
    { value: 'support' as const, label: 'Ask for help', description: 'Ask a question.', needsShopUrl: false },
];

const shopIssue = { type: 'shop_issue' as const, shopUrl: 'https://shop.example.com/a' };

const shopUrl = (): HTMLInputElement | null => screen.queryByRole('textbox', { name: 'Shop URL' });

test('a link beside a shop opens the form on that shop', () => {
    renderOnPage(<Support types={types} prefill={shopIssue} />);

    expect(screen.getByRole('radio', { name: /Report a shop problem/ }).getAttribute('aria-checked')).toBe('true');
    expect(shopUrl()?.value).toBe('https://shop.example.com/a');
    expect(document.activeElement).toBe(shopUrl());
    expect(screen.getByText('Sending as Robin Example (robin@example.com)')).toBeDefined();
});

test('another choice drops the shop, here and in the address', async () => {
    const replace = vi.spyOn(router, 'replace').mockImplementation(() => undefined);
    renderOnPage(<Support types={types} prefill={shopIssue} />);

    await userEvent.click(screen.getByRole('radio', { name: /Request a shop/ }));
    expect(shopUrl()?.value).toBe('');
    expect(replace.mock.lastCall?.[0]).toMatchObject({ url: '/app/support?type=shop_request' });

    await userEvent.click(screen.getByRole('radio', { name: /Share feedback/ }));
    expect(shopUrl()).toBeNull();
    expect(replace.mock.lastCall?.[0]).toMatchObject({ url: '/app/support' });
});

test('a message that was sent empties the form and says so', async () => {
    vi.spyOn(router, 'replace').mockImplementation(() => undefined);
    const post = vi.spyOn(router, 'post').mockImplementation((_, __, options) => {
        options?.onSuccess?.({ props: {} } as never);
        options?.onFinish?.({} as never);
    });
    renderOnPage(<Support types={types} prefill={shopIssue} />, {}, '/app/support');
    const message = screen.getByRole('textbox', { name: 'Message' }) as HTMLTextAreaElement;

    await userEvent.type(message, 'The price is old.');
    await userEvent.click(screen.getByRole('button', { name: 'Send message' }));

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/support', { requestType: 'shop_issue', shopUrl: 'https://shop.example.com/a', message: 'The price is old.' }]);
    expect((await screen.findByTestId('support-sent')).textContent).toContain('Message sent');
    expect([message.value, shopUrl()?.value]).toEqual(['', '']);
});

test('a message that was not sent stays, with the reason', async () => {
    vi.spyOn(router, 'post').mockImplementation((_, __, options) => {
        options?.onError?.({ form: 'We could not send your message.' }, {} as never);
        options?.onFinish?.({} as never);
    });
    renderOnPage(<Support types={types} prefill={{ type: 'support', shopUrl: '' }} />);
    const message = screen.getByRole('textbox', { name: 'Message' }) as HTMLTextAreaElement;

    await userEvent.type(message, 'Please help me.');
    await userEvent.click(screen.getByRole('button', { name: 'Send message' }));

    expect((await screen.findByRole('alert')).textContent).toBe('We could not send your message.');
    expect(message.value).toBe('Please help me.');
    expect(screen.queryByTestId('support-sent')).toBeNull();
});
