import { ClockIcon, PencilSquareIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { ProHint } from '@/components/shell/Pro';
import { ButtonLink } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Heading, Text } from '@/components/ui/Text';
import { Tooltip } from '@/components/ui/Tooltip';
import { route } from '@/lib/routes';
import type { Alerts } from '@/types/product-page';

export function AlertsCard({ productId, alerts }: { productId: string; alerts: Alerts }): ReactElement {
    return (
        <Card data-test="alerts-card">
            <div className="flex items-center gap-1">
                <Heading size="lg" level={2} className="font-semibold! tracking-tight">Alerts</Heading>
                {/* The threshold is the one figure on this page the user sets, so it carries its own way back to the form. */}
                <Tooltip content="Edit alert threshold">
                    <ButtonLink size="xs" variant="subtle" icon={PencilSquareIcon} href={route('app.products.edit', { product: productId })} aria-label="Edit alert threshold" data-test="edit-alert-threshold" />
                </Tooltip>
            </div>
            <Text size="sm" className="mt-0.5 text-zinc-500">DipCatch tells you when a price meets one of these.</Text>
            <p className="mt-3 text-2xl font-semibold tracking-tight tabular-nums" data-test="alert-rules">{alerts.rule}</p>
            {alerts.note !== null && <p className="text-base text-zinc-500 sm:text-sm dark:text-zinc-400">{alerts.note}</p>}
            {alerts.others.map(({ text, pack }) => (
                <p key={text} className="mt-1 text-base font-medium text-zinc-600 tabular-nums sm:text-sm dark:text-zinc-300">
                    {text}
                    {pack !== null && <span className="font-normal text-zinc-500 dark:text-zinc-400"> ({pack})</span>}
                </p>
            ))}
            {alerts.confirmingDrop && (
                <p className="mt-3 flex items-start gap-1.5 text-base text-zinc-500 sm:text-sm dark:text-zinc-400" data-test="confirming-drop">
                    <ClockIcon className="mt-1 size-4 shrink-0 sm:mt-0.5" aria-hidden="true" />
                    <span>Confirming a large drop. The alert follows once a second reading agrees.</span>
                </p>
            )}
            {alerts.recheckHint !== null && <ProHint upsell className="mt-4" data-test="recheck-pro-hint">{alerts.recheckHint}</ProHint>}
        </Card>
    );
}
