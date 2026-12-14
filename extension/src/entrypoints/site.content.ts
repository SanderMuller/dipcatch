import { defineContentScript } from 'wxt/utils/define-content-script';
import { rememberSiteAppearance } from '../settings/store';
import { config } from '../shared/config';

/**
 * Runs on the DipCatch site only, and reads one thing: its Appearance
 * setting, which the site keeps in this browser's local storage rather than
 * on the account. The popup and the panel follow it unless the user picks
 * their own in the extension's settings.
 */
export default defineContentScript({
    matches: [`${config.apiUrl}/*`],
    runAt: 'document_idle',
    main() {
        let last: string | null | undefined;

        const read = (): void => {
            const value = window.localStorage.getItem('flux.appearance');

            if (value !== last) {
                last = value;
                void rememberSiteAppearance(value);
            }
        };

        read();
        // The site switches theme by a class on <html>, also when the user
        // changes the setting there.
        new MutationObserver(read).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    },
});
