import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Values = Record<string, string | boolean>;

type AuthForm<T extends Values> = {
    data: T;
    set: <K extends keyof T>(field: K) => (value: T[K] extends boolean ? boolean : string) => void;
    errors: Partial<Record<string, string>>;
    processing: boolean;
    submit: (event: FormEvent<HTMLFormElement>) => void;
};

/**
 * A form for signing in or up. `secrets` are emptied after every attempt, as a
 * page that loads again would do.
 */
export function useAuthForm<T extends Values>(url: string, initial: T, secrets: ReadonlyArray<keyof T & string>, onError?: () => void): AuthForm<T> {
    const form = useForm<Values>(initial);
    // The page's errors, not the form's own: a failed sign-in with Google or
    // Apple comes back here with a full page load.
    const errors = usePage().props.errors as Partial<Record<string, string>>;

    return {
        data: form.data as T,
        set: (field) => (value): void => {
            form.setData((current) => ({ ...current, [field]: value }));
        },
        errors,
        processing: form.processing,
        submit: (event): void => {
            event.preventDefault();

            if (form.processing) {
                return;
            }

            const filled = filledByBrowser(event.currentTarget, form.data);
            form.transform((data) => ({ ...data, ...filled }));
            form.post(url, {
                onError: () => {
                    onError?.();
                },
                onFinish: () => {
                    form.setData((current) => ({ ...current, ...Object.fromEntries(secrets.map((secret) => [secret, ''])) }));
                },
            });
        },
    };
}

/** Some browsers fill in a saved password without an event, so React has not seen it. */
function filledByBrowser(form: HTMLFormElement, data: Values): Values {
    const typed = new FormData(form);
    const filled: Values = {};

    for (const [field, value] of Object.entries(data)) {
        const inPage = typed.get(field);

        if (value === '' && typeof inPage === 'string' && inPage !== '') {
            filled[field] = inPage;
        }
    }

    return filled;
}
