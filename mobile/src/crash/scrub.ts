import type { Breadcrumb, ErrorEvent } from '@sentry/react-native';

const REMOVED = '[removed]';

/** Names whose value is a secret or a person's address, such as `purchase_token` and `Authorization`. */
const SECRET_NAME = /token|authorization|cookie|password|secret|verifier|email/i;

const MAX_DEPTH = 10;

/** Takes query strings, tokens and e-mail addresses out of a text. */
export function scrubText(text: string): string {
    return text
        .replace(/((?:[a-z][a-z0-9+.-]*:\/)?\/[^\s?#"'<>]*)[?#][^\s"'<>]*/gi, '$1')
        .replace(/\b(Bearer|Basic)\s+\S+/gi, `$1 ${REMOVED}`)
        // Access, refresh, push and purchase tokens and PKCE verifiers have no name in a message, but all are long.
        .replace(/[\w.:~+=-]{80,}/g, REMOVED)
        .replace(/[\w.+-]+@[\w-]+(\.[\w-]+)+/g, REMOVED);
}

function scrub(value: unknown, depth = 0): unknown {
    if (typeof value === 'string') {
        return scrubText(value);
    }

    if (typeof value !== 'object' || value === null) {
        return value;
    }

    if (depth >= MAX_DEPTH) {
        return REMOVED;
    }

    if (Array.isArray(value)) {
        return value.map((item) => scrub(item, depth + 1));
    }

    return Object.fromEntries(
        Object.entries(value).map(([name, item]) => [name, SECRET_NAME.test(name) ? REMOVED : scrub(item, depth + 1)]),
    );
}

/** Runs on each breadcrumb as it is made, so a native crash report, which skips `scrubEvent()`, holds clean ones too. */
export function scrubBreadcrumb(breadcrumb: Breadcrumb): Breadcrumb {
    const { data, ...rest } = breadcrumb;
    // What was logged to the console can be any object. The message has it as text.
    const { arguments: _logged, ...kept } = data ?? {};

    return scrub({ ...rest, data: kept }) as Breadcrumb;
}

export function scrubEvent(event: ErrorEvent): ErrorEvent {
    const { user, message, logentry, exception, breadcrumbs, request, extra, contexts, tags, transaction } = event;

    return {
        ...event,
        ...(scrub({ message, logentry, exception, request, extra, contexts, tags, transaction }) as Partial<ErrorEvent>),
        breadcrumbs: breadcrumbs?.map(scrubBreadcrumb),
        // The id is a random one that Sentry makes for each installation.
        user: user?.id === undefined ? undefined : { id: user.id },
    };
}
