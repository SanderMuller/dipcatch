import { fakeBrowser } from 'wxt/testing/fake-browser';
import messages from '../public/_locales/en/messages.json';

type Messages = Record<string, { message: string; placeholders?: Record<string, { content: string }> }>;

/**
 * The fake browser leaves i18n unmocked. Answer from the real English
 * messages, placeholders filled the way the browser fills them.
 */
fakeBrowser.i18n.getMessage = ((key: string, substitutions?: string | string[]): string => {
    const entry = (messages as Messages)[key];

    if (entry === undefined) {
        return '';
    }

    let values: string[] = [];

    if (Array.isArray(substitutions)) {
        values = substitutions;
    } else if (substitutions !== undefined) {
        values = [substitutions];
    }

    return entry.message.replace(/\$([A-Z_]+)\$/g, (_match, name: string) => {
        const content = entry.placeholders?.[name.toLowerCase()]?.content ?? '';
        const index = Number(content.replace('$', '')) - 1;

        return values[index] ?? '';
    });
}) as typeof fakeBrowser.i18n.getMessage;

fakeBrowser.i18n.getUILanguage = () => 'en';
