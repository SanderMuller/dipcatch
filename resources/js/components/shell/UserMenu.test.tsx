import { router } from '@inertiajs/react';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { renderOnPage, testUser } from '@/test/render';
import { UserMenu } from './UserMenu';

test('signing out posts the form and makes the pages in the history unreadable', async () => {
    const clearHistory = vi.spyOn(router, 'clearHistory').mockImplementation(() => undefined);
    const submitted = vi.fn<(action: string | null) => void>();
    renderOnPage(<UserMenu user={testUser} />);
    document.addEventListener('submit', (event) => {
        event.preventDefault();
        submitted((event.target as HTMLFormElement).getAttribute('action'));
    }, { once: true });

    await userEvent.click(screen.getByTestId('sidebar-menu-button'));
    expect(clearHistory).not.toHaveBeenCalled();
    await userEvent.click(await screen.findByTestId('logout-button'));

    expect(clearHistory).toHaveBeenCalledTimes(1);
    expect(submitted).toHaveBeenCalledWith('/logout');
});
