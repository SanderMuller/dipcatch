import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'wxt';
import { assertStoreBuild } from './src/shared/storeBuild';

/**
 * One config, two browsers. `manifestVersion: 3` keeps Firefox on MV3, which
 * WXT would otherwise build as MV2.
 *
 * Values come from the environment file (see `.env.example`). None of them is
 * a secret: the OAuth client is public and the Chrome `key` is a public key.
 */
export default defineConfig({
    srcDir: 'src',
    outDir: 'dist',
    manifestVersion: 3,
    vite: () => ({
        plugins: [tailwindcss()],
        oxc: {
            jsx: {
                runtime: 'automatic',
                importSource: 'preact',
            },
        },
    }),
    hooks: {
        'zip:start': () => assertStoreBuild(process.env),
        'build:manifestGenerated': (_wxt, manifest) => {
            // The page script is registered at run time, and only once the
            // user grants page access. WXT adds its match pattern to the
            // install-time host permissions; take it back out, or the opt-in
            // would be asked for at install.
            manifest.host_permissions = (manifest.host_permissions ?? []).filter((pattern: string) => pattern !== 'https://*/*');

            // WXT names the action after the popup's <title>.
            if (manifest.action !== undefined) {
                manifest.action.default_title = '__MSG_actionTitle__';
            }
        },
    },
    manifest: ({ browser }) => ({
        name: '__MSG_extName__',
        description: '__MSG_extDescription__',
        default_locale: 'en',
        permissions: ['activeTab', 'scripting', 'storage', 'identity', 'contextMenus'],
        // Asked for only by the "Show DipCatch on shop pages" setting.
        optional_host_permissions: ['https://*/*'],
        // The DipCatch API itself.
        // Read here, not at the top of this file: WXT loads the environment
        // file after it reads this one.
        host_permissions: [`${(process.env.WXT_DIPCATCH_URL ?? 'https://dipcatch.eu').replace(/\/$/, '')}/*`],
        commands: {
            _execute_action: {
                suggested_key: {
                    default: 'Alt+Shift+D',
                },
            },
        },
        ...(browser === 'chrome' && process.env.WXT_CHROME_PUBLIC_KEY
            ? { key: process.env.WXT_CHROME_PUBLIC_KEY }
            : {}),
        ...(browser === 'firefox'
            ? {
                browser_specific_settings: {
                    gecko: {
                        id: process.env.WXT_GECKO_ID ?? 'extension@dipcatch.eu',
                        // Firefox asks for consent to the data below from 140. Mozilla
                        // refuses an older minimum without a consent page of our own.
                        strict_min_version: '140.0',
                        data_collection_permissions: {
                            // The pages a user tracks, and their DipCatch sign-in.
                            required: ['browsingActivity', 'authenticationInfo'],
                        },
                    },
                },
            }
            : {}),
    }),
});
