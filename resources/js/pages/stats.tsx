import { ArrowTrendingDownIcon } from '@heroicons/react/16/solid';
import { ChartBarIcon } from '@heroicons/react/20/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { SavingsChart } from '@/components/stats/SavingsChart';
import type { Savings } from '@/components/stats/SavingsChart';
import { Callout } from '@/components/ui/Callout';
import { Card } from '@/components/ui/Card';
import { Heading, Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';

type SentAlert = {
    id: string;
    title: string;
    /** Null when the alert names no product. */
    productId: string | null;
    percent: string | null;
    amount: string | null;
    bundle: string | null;
    sentAt: string | null;
};

type Props = {
    /** Null until the first price drop. */
    savings: Savings | null;
    recentAlerts: SentAlert[];
};

export default function Stats({ savings, recentAlerts }: Props): ReactElement {
    return (
        <div>
            <Heading size="xl" level={1} className="text-2xl! font-semibold! tracking-tight sm:text-3xl!">Stats</Heading>
            <Text className="mt-1 max-w-[60ch] text-pretty dark:text-zinc-400!">The history behind your alerts. The dashboard shows what is happening now.</Text>

            <div className="mt-8">
                <Heading size="lg" level={2} className="font-semibold! tracking-tight">Savings by month</Heading>
                <Text size="sm" className="mt-0.5 max-w-[60ch] text-pretty dark:text-zinc-400!">
                    Added up from every alert we sent in the last twelve months. One bar per currency, and we never convert between them.
                </Text>

                {savings === null
                    ? <Callout className="mt-6" icon={ChartBarIcon} heading="Nothing to plot yet">The chart fills in as soon as we alert you on your first price drop.</Callout>
                    : <Card className="mt-6"><SavingsChart savings={savings} /></Card>}
            </div>

            {recentAlerts.length > 0 && (
                <div className="mt-8">
                    <Heading size="lg" level={2} className="font-semibold! tracking-tight">Recent alerts</Heading>
                    <Text size="sm" className="mt-0.5 dark:text-zinc-400!">What DipCatch has told you, newest first. The bell empties itself. This list does not.</Text>

                    <Card className="mt-6">
                        <ol role="list">
                            {recentAlerts.map((alert) => <AlertRow key={alert.id} alert={alert} />)}
                        </ol>
                    </Card>
                </div>
            )}
        </div>
    );
}

/** One stop on the line that joins the alerts. */
function AlertRow({ alert }: { alert: SentAlert }): ReactElement {
    return (
        <li className="group relative flex gap-3 pb-6 last:pb-0" data-test="recent-alert">
            <span className="absolute top-8 bottom-1 left-3 w-px bg-zinc-200 group-last:hidden dark:bg-white/15" aria-hidden="true" />
            <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-green-400/20 text-green-800 dark:bg-green-400/40 dark:text-green-200" aria-hidden="true">
                <ArrowTrendingDownIcon className="size-4" />
            </span>
            <div className="min-w-0 pt-0.5">
                <Heading level={3}>
                    {alert.productId === null ? alert.title : <Link href={route('app.products.show', { product: alert.productId })} className="underline-offset-4 hover:underline">{alert.title}</Link>}
                    {alert.sentAt !== null && <Text as="span" className="font-normal"> · {alert.sentAt}</Text>}
                </Heading>
                <Text className="mt-1 tabular-nums">
                    <span className="font-semibold text-savings-strong">{alert.percent ?? '—'}</span>
                    {[alert.amount, alert.bundle].filter((part) => part !== null).map((part) => ` · ${part}`)}
                </Text>
            </div>
        </li>
    );
}
