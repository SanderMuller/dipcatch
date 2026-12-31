import { InformationCircleIcon } from '@heroicons/react/16/solid';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { ProHint } from '@/components/shell/Pro';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Segmented } from '@/components/ui/Choice';
import { Heading, Text } from '@/components/ui/Text';
import { Tooltip } from '@/components/ui/Tooltip';
import type { ChartField, PriceHistory } from '@/types/product-page';
import { PriceChanges } from './PriceChanges';
import { PriceChart } from './PriceChart';

const DEFAULT_RANGE = '90';

export function PriceHistoryCard({ productId, history }: { productId: string; history: PriceHistory }): ReactElement {
    const { range, perUnit, rows, lines } = history;
    const [basis, setBasis] = useBasis(history);
    const [picked, pick] = useRange(range);
    const line = lines[basis] ?? lines.price;

    return (
        <Card data-test="price-history">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <Heading size="lg" level={2} className="font-semibold! tracking-tight">Price over time</Heading>
                    <Text size="sm" className="mt-0.5 text-zinc-500">
                        {basis === 'unit' ? `Price ${perUnit ?? ''}, at the shop that is the best value.` : 'Price per pack, at the shop with the lowest price.'}
                    </Text>
                </div>
                <Segmented
                    size="sm"
                    value={picked}
                    onChange={pick}
                    options={history.ranges.map(({ value, label, short }) => ({ value, 'label': short, 'aria-label': label }))}
                    aria-label="Range"
                    data-test="price-history-range"
                />
            </div>
            {perUnit !== null && (
                <div className="mt-3 flex items-center justify-end gap-2">
                    <Segmented
                        size="sm"
                        value={basis}
                        onChange={setBasis}
                        options={[{ value: 'unit', label: 'Best value' }, { value: 'price', label: 'Lowest price' }]}
                        aria-label="Show"
                        data-test="price-history-basis"
                    />
                    <Tooltip content={`Lowest price follows the lowest pack price. That can be a small pack that costs more ${perUnit} than a bigger one.`}>
                        <Button icon={InformationCircleIcon} size="sm" variant="subtle" className="-me-2" aria-label="About lowest price" />
                    </Tooltip>
                </div>
            )}
            {history.notice !== null && <ProHint className="mt-4" data-test="history-pro-hint">{history.notice}</ProHint>}
            {rows.length === 0
                ? <Text className="mt-4 text-zinc-500">No price history yet.</Text>
                : <PriceChart key={basis} history={history} field={basis} line={line} />}
            {history.changes !== null && <PriceChanges productId={productId} history={history} access={history.changes} />}
        </Card>
    );
}

/** The line that shows. A choice counts for the data it was made on: another range opens on its own best line. */
function useBasis(history: PriceHistory): [ChartField, (basis: ChartField) => void] {
    const opened = `${history.perUnit ?? ''}-${history.basis}-${history.range}`;
    const [choice, setChoice] = useState<{ opened: string; basis: ChartField } | null>(null);

    return [
        choice?.opened === opened ? choice.basis : history.basis,
        (basis): void => {
            setChoice({ opened, basis });
        },
    ];
}

/** The range stays in the address. The click shows at once; the chart follows. */
function useRange(range: string): [string, (range: string) => void] {
    const { url } = usePage();
    const [pending, setPending] = useState<string | null>(null);

    const pick = (next: string): void => {
        const address = new URL(url, window.location.origin);
        address.searchParams.delete('range');

        if (next !== DEFAULT_RANGE) {
            address.searchParams.set('range', next);
        }

        router.get(address.pathname + address.search, {}, {
            only: ['history'],
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onStart: () => {
                setPending(next);
            },
            onFinish: () => {
                setPending(null);
            },
        });
    };

    return [pending ?? range, pick];
}
