import { screen, waitFor } from '@testing-library/react';
import { renderOnPage } from '@/test/render';
import { PageAnnouncer } from './PageAnnouncer';

const settled = async (): Promise<void> => new Promise((resolve) => {
    setTimeout(resolve, 150);
});

test('a page is said when it replaces another one, also in another layout', async () => {
    const { unmount } = renderOnPage(<PageAnnouncer />, { title: 'Log in' });
    await settled();
    expect(screen.getByTestId('page-announcer').textContent).toBe('');
    unmount();

    renderOnPage(<PageAnnouncer />, { title: 'Dashboard' });
    await waitFor(() => {
        expect(screen.getByTestId('page-announcer').textContent).toBe('Dashboard');
    });
});
