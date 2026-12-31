import { router } from '@inertiajs/react';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, renderOnPage } from '@/test/render';
import { AiFeaturePrompt } from './AiFeaturePrompt';

const prompt = { place: 'add_shop', feature: 'shop_checks', heading: 'Shop checks come with your Pro plan.', text: 'They look for you.', switchedOnText: 'Shop checks are on.' };

test('"Not now" hides the prompt and remembers it for this place', async () => {
    const fetch = answerWith(null);
    renderOnPage(<AiFeaturePrompt prompt={prompt} />);
    await userEvent.click(screen.getByTestId('ai-feature-not-now'));

    expect(screen.queryByTestId('ai-feature-prompt')).toBeNull();
    expect(fetch.mock.calls[0]?.[0]).toBe('/app/ai-prompts/add_shop/dismiss');
});

test('switching on says so in place, with focus on the message', async () => {
    vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        void options?.onSuccess?.({} as never);
    });
    renderOnPage(<AiFeaturePrompt prompt={prompt} />);
    await userEvent.click(screen.getByTestId('ai-feature-switch-on'));

    const message = await screen.findByTestId('ai-feature-on');
    expect(message.textContent).toContain('Shop checks are on.');
    await waitFor(() => {
        expect(document.activeElement).toBe(message);
    });
});
