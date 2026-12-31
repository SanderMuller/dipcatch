import { ArrowPathIcon, ArrowTopRightOnSquareIcon, CheckCircleIcon, ClockIcon, ExclamationTriangleIcon } from '@heroicons/react/20/solid';
import { usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { PlanComparison } from '@/components/billing/PlanComparison';
import { Badge } from '@/components/ui/Badge';
import { ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Heading, Text, TextLink } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { timedRequest } from '@/lib/failures';
import { route } from '@/lib/routes';
import type { PlanComparisonData } from '@/types/billing';

type Notice = 'blocked' | 'past-due' | 'play-paused' | 'play-failed';

export type BillingData = {
    isPro: boolean;
    status: string;
    notice: Notice[];
    usage: {
        products: ProductUsage;
        shops: number | null;
        recheckHours: number;
        historyDays: number;
    };
    portalUrl: string | null;
    playUrl: string | null;
    /** Null for an account that cannot upgrade. */
    comparison: PlanComparisonData | null;
    notOnSale: boolean;
    aiHelp: Array<{ label: string; hint: string; on: boolean }> | null;
};

type ProductUsage = { count: number; max: number | null; usedPercent: number | null; note: string | null };

type Props = {
    billing: BillingData;
    /** Stripe's checkout sent the customer back here. */
    checkoutDone: boolean;
};

export default function Billing({ billing, checkoutDone }: Props): ReactElement {
    return (
        <div>
            <Heading size="xl" level={1} className="text-2xl! font-semibold! tracking-tight sm:text-3xl!">Plan &amp; billing</Heading>
            <Text className="mt-1 max-w-[60ch] text-pretty dark:text-zinc-400!">Your plan, how much of it you use, and where to change how you pay.</Text>

            {checkoutDone && <CheckoutStatus isPro={billing.isPro} isBlocked={billing.notice.includes('blocked')} />}
            {billing.notice.map((notice) => <PaymentNotice key={notice} notice={notice} portalUrl={billing.portalUrl} />)}

            <Plan billing={billing} />

            {billing.comparison !== null && <Upgrade comparison={billing.comparison} />}
            {billing.notOnSale && <Text className="mt-6 dark:text-zinc-400!">Pro is not on sale yet.</Text>}
            {billing.aiHelp !== null && <AiHelp features={billing.aiHelp} />}
        </div>
    );
}

const POLL_MS = 2000;

const MAX_POLLS = 15;

/**
 * Stripe can send the customer back before its webhook makes the account Pro.
 * One live region for the whole wait, so the swap from waiting to welcome or
 * late is announced.
 */
function CheckoutStatus({ isPro, isBlocked }: { isPro: boolean; isBlocked: boolean }): ReactElement {
    const [polls, setPolls] = useState(0);
    const waiting = ! isPro && polls < MAX_POLLS;
    const { start, stop } = usePoll(POLL_MS, {
        ...timedRequest,
        // The rest of the layout follows the plan too, and `aiOffer` opens the Pro dialog.
        only: ['billing', 'auth', 'proPitch', 'aiOffer'],
        onSuccess: () => {
            setPolls((done) => done + 1);
        },
    }, { autoStart: false });

    useEffect(() => {
        if (! waiting) {
            return undefined;
        }

        start();

        return stop;
    }, [waiting, start, stop]);

    return (
        <div role="status">
            {isPro && ! isBlocked && <Callout variant="success" className="mt-6" icon={CheckCircleIcon} heading="Welcome to Pro" data-test="checkout-welcome">Every Pro feature is yours now.</Callout>}
            {waiting && (
                <Callout className="mt-6" icon={ArrowPathIcon} heading="Setting up Pro" data-test="checkout-waiting">
                    Thanks for your payment. Pro switches on as soon as Stripe confirms it, which takes a few seconds.
                </Callout>
            )}
            {! isPro && ! waiting && (
                <Callout className="mt-6" icon={ClockIcon} heading="Pro is on its way" data-test="checkout-slow">
                    Stripe has not confirmed your payment yet. Pro switches on by itself once it does, usually within a few minutes. Reload this page in a moment, or contact support if it takes longer.
                </Callout>
            )}
        </div>
    );
}

function PaymentNotice({ notice, portalUrl }: { notice: Notice; portalUrl: string | null }): ReactElement {
    switch (notice) {
        case 'blocked':
            return (
                <Callout variant="danger" className="mt-6" icon={ExclamationTriangleIcon} heading="Pro is paused after a chargeback">
                    A payment was charged back and lost, so Pro features are off. Everything you track is untouched and still being checked. Contact support to sort it out.
                </Callout>
            );
        case 'past-due':
            // Pro survives a late payment, so this does not threaten what is not at risk.
            return (
                <Callout
                    variant="warning"
                    className="mt-6"
                    icon={ExclamationTriangleIcon}
                    heading="Your last payment did not go through"
                    actions={portalUrl !== null && <ButtonLink size="sm" href={portalUrl} external>Update payment details</ButtonLink>}
                >
                    Update your card to keep Pro. Your tracked products keep working either way.
                </Callout>
            );
        case 'play-paused':
            return <Callout variant="warning" className="mt-6" icon={ExclamationTriangleIcon} heading="Your Google Play subscription is paused" data-test="play-on-hold">Resume it in Google Play to get Pro back.</Callout>;
        case 'play-failed':
            return <Callout variant="warning" className="mt-6" icon={ExclamationTriangleIcon} heading="Your Google Play payment failed" data-test="play-on-hold">Fix it in Google Play to get Pro back.</Callout>;
    }
}

function Plan({ billing: { isPro, status, usage, portalUrl, playUrl } }: { billing: BillingData }): ReactElement {
    return (
        <div className="mt-8 overflow-hidden rounded-2xl bg-paper ring-1 ring-line dark:bg-zinc-900 dark:ring-white/10">
            <div className="flex flex-col gap-5 p-6 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                    <Text size="sm" className="dark:text-zinc-400!">Your plan</Text>
                    <p className="mt-1 text-2xl font-semibold tracking-tight text-ink dark:text-white" data-test="plan-name">{isPro ? 'Pro' : 'Free'}</p>
                    <Text className="mt-1 text-pretty text-zinc-600! dark:text-zinc-400!" data-test="plan-status">{status}</Text>
                </div>

                <div className="flex shrink-0 flex-wrap items-center gap-2">
                    {portalUrl !== null && <ButtonLink href={portalUrl} external variant="filled" iconTrailing={ArrowTopRightOnSquareIcon}>Manage subscription</ButtonLink>}
                    {playUrl !== null && <ButtonLink href={playUrl} variant="filled" iconTrailing={ArrowTopRightOnSquareIcon} target="_blank" rel="noopener">Manage in Google Play</ButtonLink>}
                    {isPro && <ButtonLink href={route('pricing')} external variant="ghost">Compare plans</ButtonLink>}
                </div>
            </div>

            {portalUrl !== null && (
                <p className="-mt-2 px-6 pb-5 text-sm text-pretty text-zinc-500 dark:text-zinc-400">Your card, invoices and cancelling live in Stripe, where payments are handled.</p>
            )}

            <div className="@container border-t border-ink/10 dark:border-white/10">
                <dl className="grid grid-cols-2 @2xl:grid-cols-4">
                    <Products usage={usage.products} />
                    <Stat label="Shops per product">{usage.shops ?? 'No limit'}</Stat>
                    <Stat label="Price checks">Every {usage.recheckHours} h</Stat>
                    <Stat label="Price history">{usage.historyDays} days</Stat>
                </dl>
            </div>
        </div>
    );
}

function Stat({ label, labelId, below, children }: { label: string; labelId?: string | undefined; below?: ReactNode; children: ReactNode }): ReactElement {
    return (
        <div className="border-ink/10 px-6 py-5 even:border-l dark:border-white/10 [&:nth-child(n+3)]:border-t @2xl:[&:nth-child(n+3)]:border-t-0 @2xl:[&:not(:first-child)]:border-l">
            <dt id={labelId} className="truncate text-sm text-zinc-500 dark:text-zinc-400">{label}</dt>
            <dd className="mt-1 text-lg font-semibold text-ink tabular-nums dark:text-white">{children}</dd>
            {below !== undefined && below !== false && <dd>{below}</dd>}
        </div>
    );
}

function Products({ usage: { count, max, usedPercent, note } }: { usage: ProductUsage }): ReactElement {
    const bar = max !== null && usedPercent !== null && (
        <>
            <div
                className="mt-3 h-1.5 overflow-hidden rounded-full bg-ink/10 dark:bg-white/10"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={max}
                aria-valuenow={Math.min(count, max)}
                aria-valuetext={`${count} of ${max}`}
                aria-labelledby="products-used"
            >
                <div className={cn('h-full rounded-full', barColor(count >= max, usedPercent))} style={{ width: `${usedPercent}%` }} />
            </div>
            <p className="mt-2 text-sm text-zinc-500 dark:text-zinc-400">{note}</p>
        </>
    );

    return (
        <Stat label="Products" labelId="products-used" below={bar}>
            {count} <span className="font-normal text-zinc-500 dark:text-zinc-400">{max === null ? 'tracked, no limit' : `of ${max}`}</span>
        </Stat>
    );
}

function barColor(isFull: boolean, usedPercent: number): string {
    if (isFull) {
        return 'bg-alert';
    }

    return usedPercent >= 80 ? 'bg-chart' : 'bg-savings';
}

function Upgrade({ comparison }: { comparison: PlanComparisonData }): ReactElement {
    const { trialDays, price, yearlyPrice } = comparison;
    const offersTrial = trialDays !== null;

    return (
        <section className="mt-12" aria-labelledby="pro-compare">
            <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                <div>
                    <h2 id="pro-compare" className="text-xl font-semibold tracking-tight text-ink dark:text-white">Free and Pro, side by side</h2>
                    <p className="mt-1 max-w-[60ch] text-base text-pretty text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {offersTrial ? `Start a ${trialDays}-day trial, then ${price} a month. Cancel any time.` : `${price} a month. Cancel any time.`}
                    </p>
                </div>
                <TextLink href={route('app.pro')} className="text-sm">See everything Pro adds</TextLink>
            </div>

            <PlanComparison
                className="mt-6"
                comparison={comparison}
                label={offersTrial ? `Start ${trialDays}-day trial` : 'Upgrade to Pro'}
                short={offersTrial ? 'Try free' : 'Get Pro'}
                yearlyLabel={offersTrial ? `Or ${yearlyPrice} a year after the trial` : `Or ${yearlyPrice} a year`}
            />
        </section>
    );
}

function AiHelp({ features }: { features: NonNullable<BillingData['aiHelp']> }): ReactElement {
    return (
        <section className="mt-8" aria-labelledby="ai-help">
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <Heading size="lg" level={2} id="ai-help" className="font-semibold! tracking-tight">AI help in your plan</Heading>
                <TextLink href={route('product-features.edit')} className="text-sm">Change in Product features</TextLink>
            </div>
            <Text className="mt-0.5 max-w-[60ch] text-pretty dark:text-zinc-400!">Included in Pro. Each one stays off until you switch it on.</Text>

            <ul role="list" className="mt-4 divide-y divide-ink/10 border-y border-ink/10 dark:divide-white/10 dark:border-white/10">
                {features.map(({ label, hint, on }) => (
                    <li key={label} className="flex items-center justify-between gap-4 py-3">
                        <div className="min-w-0">
                            <p className="font-medium text-ink dark:text-white">{label}</p>
                            <p className="text-sm text-pretty text-zinc-500 dark:text-zinc-400">{hint}</p>
                        </div>
                        <Badge color={on ? 'green' : 'zinc'} size="sm" className="shrink-0">{on ? 'On' : 'Off'}</Badge>
                    </li>
                ))}
            </ul>
        </section>
    );
}
