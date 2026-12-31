import { Link, usePage } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { Separator } from '@/components/ui/Card';
import { Heading, Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import type { RouteName } from '@/lib/routes';

type Item = { label: string; route: Extract<RouteName, 'profile.edit' | 'notifications.edit' | 'product-features.edit' | 'security.edit' | 'appearance.edit'>; test?: string };

const items: Item[] = [
    { label: 'Profile', route: 'profile.edit' },
    { label: 'Notifications', route: 'notifications.edit' },
    { label: 'Product features', route: 'product-features.edit', test: 'settings-nav-product-features' },
    { label: 'Security', route: 'security.edit' },
    { label: 'Appearance', route: 'appearance.edit' },
];

/** The settings pages share a heading and a side menu. */
export function SettingsLayout({ children }: { children?: ReactNode }): ReactElement {
    const { props: { hasProductFeatures }, url } = usePage<{ hasProductFeatures?: boolean }>();
    const path = url.split(/[?#]/, 1)[0];

    return (
        <section className="w-full">
            <div className="relative mb-6 w-full">
                <Heading size="xl" level={1}>Settings</Heading>
                <Text size="lg" className="mt-1 mb-6">Manage your profile and account settings</Text>
                <Separator className="opacity-50" />
            </div>
            <div className="flex items-start max-md:flex-col">
                <div className="me-10 w-full pb-4 md:w-[220px]">
                    <nav aria-label="Settings" className="flex flex-col">
                        {items.filter((item) => item.route !== 'product-features.edit' || hasProductFeatures === true).map((item) => (
                            <Link
                                key={item.route}
                                href={route(item.route)}
                                aria-current={path === route(item.route) ? 'page' : undefined}
                                className={cn(
                                    'my-px flex h-10 items-center rounded-lg px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-brand lg:h-8',
                                    path === route(item.route)
                                        ? 'bg-zinc-800/[4%] text-accent-content dark:bg-white/[7%]'
                                        : 'text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 dark:text-white/80 dark:hover:bg-white/[7%] dark:hover:text-white',
                                )}
                                data-test={item.test}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                </div>
                <Separator className="md:hidden" />
                <div className="flex-1 self-stretch max-md:pt-6">{children}</div>
            </div>
        </section>
    );
}

/** One settings page: its heading, what it is for, and its form. */
export function SettingsSection({ heading, subheading, children, className }: { heading: string; subheading: string; children: ReactNode; className?: string | undefined }): ReactElement {
    return (
        <>
            <Heading level={2}>{heading}</Heading>
            <Text>{subheading}</Text>
            <div className={cn('mt-5 w-full', className ?? 'max-w-lg')}>{children}</div>
        </>
    );
}
