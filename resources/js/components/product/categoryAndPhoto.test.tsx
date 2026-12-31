import { router } from '@inertiajs/react';
import { fireEvent, screen } from '@testing-library/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { shopNamed } from '@/test/addShop';
import { answerWith, renderOnPage } from '@/test/render';
import { CategoryField } from './CategoryField';
import type { CategoryHelp } from './CategoryField';
import { CategorySuggestion } from './CategorySuggestion';
import { ShopImagePicker } from './ShopImagePicker';

const coffee = { value: 'food.coffee_tea', label: 'Coffee & tea' };

function Form({ help, start = '' }: { help: CategoryHelp; start?: string | undefined }): ReactElement {
    const [value, setValue] = useState(start);
    const [used, setUsed] = useState(false);

    return (
        <>
            <CategoryField
                productId="p1"
                value={value}
                onChange={setValue}
                groups={[{ label: 'Food', options: [coffee] }]}
                help={help}
                onSuggestionUsed={() => {
                    setUsed(true);
                }}
                error={undefined}
            />
            {used && <p>Used</p>}
        </>
    );
}

function field(): HTMLSelectElement {
    return screen.getByLabelText<HTMLSelectElement>('Category');
}

test('asks for a category, and "Use it" only fills the field', async () => {
    const asked = answerWith({ suggestion: coffee, message: null });
    const post = vi.spyOn(router, 'post');
    renderOnPage(<Form help={{ canAsk: true, suggestion: null, aiPrompt: null }} />);

    fireEvent.click(screen.getByRole('button', { name: 'Suggest a category' }));
    expect(screen.getByRole('status').textContent).toBe('Looking at the product…');
    fireEvent.click(await screen.findByRole('button', { name: 'Use it' }));

    expect(asked.mock.calls[0]?.[0]).toBe('/app/products/p1/category-suggestion');
    expect(field().value).toBe('food.coffee_tea');
    expect(screen.getByText('Used')).toBeDefined();
    expect(screen.queryByTestId('category-suggestion')).toBeNull();
    expect(post).not.toHaveBeenCalled();
});

test('says why there is no suggestion', async () => {
    answerWith({ suggestion: null, message: 'No suggestion right now. Try again in a moment.' });
    renderOnPage(<Form help={{ canAsk: true, suggestion: null, aiPrompt: null }} />);

    fireEvent.click(screen.getByRole('button', { name: 'Suggest a category' }));

    expect(await screen.findByText('No suggestion right now. Try again in a moment.')).toBeDefined();
});

test('a suggestion from before is there, and a decline is kept on the server', () => {
    const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        void options?.onSuccess?.({} as never);
    });
    renderOnPage(<Form help={{ canAsk: true, suggestion: coffee, aiPrompt: null }} />);
    expect(screen.getByText('Suggested category:').textContent).toContain('Coffee & tea');

    fireEvent.click(screen.getByRole('button', { name: 'Not this one' }));

    expect(post.mock.calls[0]?.[0]).toBe('/app/products/p1/category-suggestion/decline');
    expect(field().value).toBe('');
    expect(screen.getByRole('button', { name: 'Suggest a category' })).toBeDefined();
});

test('a free account sees the button switched off, with the way to Pro', () => {
    const asked = answerWith({});
    renderOnPage(<Form help={{ canAsk: false, suggestion: null, aiPrompt: null }} />);

    const button = screen.getByRole('button', { name: 'Suggest a category' });
    fireEvent.click(button);

    expect(button.getAttribute('aria-disabled')).toBe('true');
    expect(screen.getByRole('link', { name: 'Get Pro' }).getAttribute('href')).toBe('/app/pro');
    expect(asked).not.toHaveBeenCalled();
});

test.each([
    ['without a key for the AI', null, ''],
    ['once there is a category', { canAsk: true, suggestion: null, aiPrompt: null }, coffee.value],
])('offers no suggestion %s', (_case, help, start) => {
    renderOnPage(<Form help={help} start={start} />);

    expect(screen.queryByTestId('category-suggestion')).toBeNull();
});

test('outside a form, "Use it" saves the category', () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    renderOnPage(<CategorySuggestion productId="p1" label="Coffee & tea" />);

    fireEvent.click(screen.getByRole('button', { name: 'Use it' }));

    expect(post.mock.calls[0]?.[0]).toBe('/app/products/p1/category-suggestion/accept');
});

test('picks a photo a shop reported, and marks the one in the field', () => {
    const onPick = vi.fn();
    const images = [{ url: 'https://a.example/1.jpg', shop: shopNamed('Alpha') }, { url: 'https://b.example/1.jpg', shop: shopNamed('Beta') }];
    renderOnPage(<ShopImagePicker images={images} value="https://a.example/1.jpg" onPick={onPick} />);

    expect(screen.getByRole('button', { name: 'Use the photo from Alpha' }).getAttribute('aria-pressed')).toBe('true');
    fireEvent.click(screen.getByRole('button', { name: 'Use the photo from Beta' }));

    expect(onPick).toHaveBeenCalledWith('https://b.example/1.jpg');
});

test('says when no shop reported a photo yet', () => {
    renderOnPage(<ShopImagePicker images={[]} value="" onPick={vi.fn()} />);

    expect(screen.getByText(/Shop images appear here after the next price check/)).toBeDefined();
});
