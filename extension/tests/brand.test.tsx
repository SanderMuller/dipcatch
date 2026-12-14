import { fireEvent, render, screen } from '@testing-library/preact';
import { config } from '../src/shared/config';
import { Brand } from '../src/ui/components';

describe('Brand', () => {
    it('opens the DipCatch site the build talks to', () => {
        const openUrl = vi.fn();
        render(<Brand openUrl={openUrl} />);

        const link = screen.getByRole('link', { name: 'DipCatch' });
        fireEvent.click(link);

        expect(link.getAttribute('href')).toBe(config.apiUrl);
        expect(openUrl).toHaveBeenCalledWith(config.apiUrl);
    });
});
