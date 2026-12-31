import { ChevronDownIcon } from '@heroicons/react/16/solid';
import { ArrowRightStartOnRectangleIcon, Cog6ToothIcon, GlobeAltIcon, WrenchScrewdriverIcon } from '@heroicons/react/24/outline';
import { router } from '@inertiajs/react';
import { useRef } from 'react';
import type { ReactElement } from 'react';
import { CsrfForm } from '@/components/ui/CsrfForm';
import { Menu, MenuButton, MenuItem, MenuSeparator } from '@/components/ui/Menu';
import { route } from '@/lib/routes';
import type { AuthUser } from '@/types/generated';

export function Avatar({ initials }: { initials: string }): ReactElement {
    return <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-zinc-200 text-sm font-medium text-zinc-800 dark:bg-zinc-600 dark:text-white" aria-hidden="true">{initials}</span>;
}

export function UserMenu({ user, className }: { user: AuthUser; className?: string | undefined }): ReactElement {
    const signOut = useRef<HTMLFormElement>(null);

    return (
        <div className={className}>
            <CsrfForm
                ref={signOut}
                action={route('logout')}
                className="hidden"
                // Signing out opens a page outside React, so this is the last moment to do it.
                onSubmit={() => {
                    router.clearHistory();
                }}
            >
                {null}
            </CsrfForm>
            <Menu
                className="min-w-56"
                trigger={(
                    <MenuButton className="group flex items-center gap-1 rounded-lg p-1 hover:bg-zinc-800/5 focus-visible:outline-2 focus-visible:outline-brand dark:hover:bg-white/10" aria-label={`Account of ${user.name}`} data-test="sidebar-menu-button">
                        <Avatar initials={user.initials} />
                        <ChevronDownIcon className="size-4 text-zinc-400 group-hover:text-zinc-800 dark:group-hover:text-white" aria-hidden="true" />
                    </MenuButton>
                )}
            >
                <div className="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                    <Avatar initials={user.initials} />
                    <div className="grid flex-1 text-start text-sm leading-tight">
                        <span className="truncate font-medium text-zinc-800 dark:text-white">{user.name}</span>
                        <span className="truncate text-zinc-500 dark:text-white/70">{user.email}</span>
                    </div>
                </div>
                <MenuSeparator />
                <MenuItem href={route('profile.edit')} icon={Cog6ToothIcon}>Settings</MenuItem>
                {user.isAdmin && <MenuItem href="/admin" external icon={WrenchScrewdriverIcon}>Admin panel</MenuItem>}
                <MenuItem href={route('home')} external icon={GlobeAltIcon} data-test="home-page-link">Home page</MenuItem>
                {/* The form is outside the menu, which goes from the page before the browser would send it. */}
                <MenuItem icon={ArrowRightStartOnRectangleIcon} className="cursor-pointer" data-test="logout-button" onSelect={() => signOut.current?.requestSubmit()}>Log out</MenuItem>
            </Menu>
        </div>
    );
}
