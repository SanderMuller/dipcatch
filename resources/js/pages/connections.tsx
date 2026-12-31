import { ArrowTopRightOnSquareIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input } from '@/components/ui/Input';
import { Heading, Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';

type Connection = {
    id: string;
    name: string;
    granted: string | null;
    expires: string | null;
};

type Props = {
    endpoint: string;
    claudeUrl: string;
    chatgptUrl: string | null;
    connections: Connection[];
};

export default function Connections({ endpoint, claudeUrl, chatgptUrl, connections }: Props): ReactElement {
    return (
        <div>
            <Heading size="xl" level={1} className="tracking-tight">Connections</Heading>
            <Text size="lg" className="mt-1 max-w-[56ch] text-pretty text-zinc-600! sm:text-sm dark:text-zinc-400!">Connect Claude or ChatGPT to this account, or disconnect an app you already allowed.</Text>

            {/* One surface with dividers, not three cards: these are sibling options, so they need separation, not elevation. */}
            <Card className="mt-6 p-0!">
                <div className="@container">
                    <dl className="grid divide-y divide-zinc-950/5 @3xl:grid-cols-3 @3xl:divide-x @3xl:divide-y-0 dark:divide-white/10">
                        <Assistant
                            name="Claude"
                            action={<ButtonLink variant="primary" iconTrailing={ArrowTopRightOnSquareIcon} href={claudeUrl} target="_blank" rel="noopener noreferrer">Connect Claude</ButtonLink>}
                        >
                            Opens DipCatch in Claude’s directory. Connect it there, then allow access.
                        </Assistant>
                        <Assistant
                            name="ChatGPT"
                            action={chatgptUrl !== null && <ButtonLink iconTrailing={ArrowTopRightOnSquareIcon} href={chatgptUrl} target="_blank" rel="noopener noreferrer">Install in ChatGPT</ButtonLink>}
                        >
                            {chatgptUrl === null
                                ? 'ChatGPT needs DipCatch in its plugin directory. That listing is not live yet. Use Claude or this website until it is.'
                                : 'Opens the DipCatch plugin in ChatGPT. Connect it there, then allow access.'}
                        </Assistant>
                        <Assistant
                            name="Other assistants"
                            action={<Input readOnly copyable name="mcp-endpoint" value={endpoint} aria-label="MCP endpoint" autoComplete="off" data-1p-ignore />}
                        >
                            Using a different assistant? Give it this address, then sign in with this account.
                        </Assistant>
                    </dl>
                </div>
            </Card>

            <ConnectedApps connections={connections} />
        </div>
    );
}

function Assistant({ name, action, children }: { name: string; action: ReactNode; children: ReactNode }): ReactElement {
    return (
        <div className="flex h-full flex-col p-5">
            <dt className="text-base font-medium text-balance sm:text-sm">{name}</dt>
            <dd className="mt-1 text-base text-pretty text-zinc-500 sm:text-sm dark:text-zinc-400">{children}</dd>
            {action !== false && <dd className="mt-auto min-w-0 pt-4">{action}</dd>}
        </div>
    );
}

function ConnectedApps({ connections }: { connections: Connection[] }): ReactElement {
    const heading = useRef<HTMLHeadingElement>(null);
    const [disconnecting, setDisconnecting] = useState<string | null>(null);

    const disconnect = (connection: Connection): void => {
        if (! window.confirm('Disconnect this app?')) {
            return;
        }

        router.delete(route('app.connections.destroy', { token: connection.id }), {
            preserveScroll: true,
            onStart: () => {
                setDisconnecting(connection.id);
            },
            // Its row is gone, and the focus with it.
            onSuccess: () => {
                heading.current?.focus();
            },
            onFinish: () => {
                setDisconnecting(null);
            },
        });
    };

    return (
        <Card className="mt-6">
            <div className="flex flex-col gap-4">
                <Heading ref={heading} size="lg" level={2} tabIndex={-1} className="focus:outline-none">Connected apps</Heading>

                {connections.length === 0 && <Text size="lg" className="py-6 text-center sm:text-sm">Nothing connected yet.</Text>}
                {connections.length > 0 && (
                    <ul role="list" className="divide-y divide-zinc-950/5 dark:divide-white/10">
                        {connections.map((connection) => (
                            <li key={connection.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0" data-test="connection">
                                <div className="min-w-0">
                                    <Text className="truncate font-medium">{connection.name}</Text>
                                    <Text size="lg" className="sm:text-sm dark:text-zinc-400!">{lifetime(connection)}</Text>
                                </div>
                                <Button
                                    className="shrink-0"
                                    size="sm"
                                    variant="danger"
                                    loading={disconnecting === connection.id}
                                    aria-label={`Disconnect ${connection.name}`}
                                    onClick={() => {
                                        disconnect(connection);
                                    }}
                                >
                                    Disconnect
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Card>
    );
}

function lifetime({ granted, expires }: Connection): string {
    return [granted === null ? null : `Granted ${granted}`, expires === null ? null : `Expires ${expires}`].filter((part) => part !== null).join(' · ');
}
