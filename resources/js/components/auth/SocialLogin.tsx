import type { ReactElement } from 'react';
import { ButtonLink } from '@/components/ui/Button';
import { route } from '@/lib/routes';
import type { SocialProvider } from '@/types/auth';
import { OrSeparator } from './OrSeparator';

export function SocialLogin({ providers, separator = 'or with email' }: { providers: readonly SocialProvider[]; separator?: string }): ReactElement | null {
    if (providers.length === 0) {
        return null;
    }

    return (
        <>
            <div className="grid gap-3">
                {providers.map((provider) => (
                    <ButtonLink key={provider.value} href={route('social.redirect', { provider: provider.value })} external className="w-full" data-test={`social-login-${provider.value}`}>
                        <span className="flex items-center justify-center gap-2.5">
                            <SocialMark provider={provider.value} />
                            Continue with {provider.label}
                        </span>
                    </ButtonLink>
                ))}
            </div>
            <OrSeparator>{separator}</OrSeparator>
        </>
    );
}

/**
 * At Google's and Apple's published proportions. Google keeps its four
 * colours; Apple follows the text colour, so it reads in both themes.
 */
function SocialMark({ provider }: { provider: string }): ReactElement | null {
    if (provider === 'google') {
        return (
            <svg className="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path fill="#4285F4" d="M23.52 12.27c0-.85-.08-1.67-.22-2.45H12v4.64h6.46a5.52 5.52 0 0 1-2.4 3.62v3.01h3.88c2.27-2.09 3.58-5.17 3.58-8.82Z" />
                <path fill="#34A853" d="M12 24c3.24 0 5.96-1.08 7.94-2.91l-3.88-3.01c-1.08.72-2.45 1.15-4.06 1.15-3.13 0-5.78-2.11-6.73-4.95H1.26v3.11A12 12 0 0 0 12 24Z" />
                <path fill="#FBBC05" d="M5.27 14.28a7.2 7.2 0 0 1 0-4.56V6.61H1.26a12 12 0 0 0 0 10.78l4.01-3.11Z" />
                <path fill="#EA4335" d="M12 4.77c1.76 0 3.35.61 4.6 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.26 6.61l4.01 3.11C6.22 6.88 8.87 4.77 12 4.77Z" />
            </svg>
        );
    }

    if (provider === 'apple') {
        return (
            <svg className="size-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">
                <path d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701" />
            </svg>
        );
    }

    return null;
}
