import { CheckIcon } from '@heroicons/react/16/solid';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/Choice';
import { Modal, ModalActions, ModalTitle } from '@/components/ui/Modal';
import { sendQuietly } from '@/lib/http';
import { route } from '@/lib/routes';
import type { AiFeature } from '@/types/generated';
import { ProBadge } from './Pro';

/**
 * Asks a Pro account once whether to switch on the AI features its plan
 * includes and it has off. It opens by itself and reports that it did, so it
 * never opens again.
 */
export function AiOffer({ offer }: { offer: AiFeature[] | null }): ReactElement | null {
    // Kept here: the next page no longer carries the offer.
    const [features, setFeatures] = useState<AiFeature[] | null>(null);
    const [chosen, setChosen] = useState<string[]>([]);
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (offer !== null && features === null) {
            setFeatures(offer);
            setChosen(offer.map((feature) => feature.value));
            setOpen(true);
            sendQuietly(route('app.ai-offer.shown'));
        }
    }, [offer, features]);

    if (features === null) {
        return null;
    }

    const close = (): void => {
        setOpen(false);
    };

    return (
        <Modal open={open} onClose={close} className="max-w-lg" data-test="pro-ai-offer">
            <form
                className="space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    router.post(route('app.ai-offer.accept'), { features: chosen }, { preserveScroll: true, preserveState: true, onSuccess: close });
                }}
            >
                <div className="space-y-2">
                    <ProBadge />
                    <ModalTitle>Let AI do the busywork</ModalTitle>
                    <p className="text-sm text-zinc-500 dark:text-white/70">Your Pro plan includes these. They stay off until you switch them on.</p>
                </div>
                <div className="space-y-4">
                    {features.map((feature) => (
                        <div key={feature.value} className="flex items-start gap-3 rounded-xl p-3 ring-1 ring-line dark:ring-white/10">
                            <Checkbox
                                className="mt-0.5"
                                checked={chosen.includes(feature.value)}
                                onChange={(checked) => {
                                    setChosen(checked ? [...chosen, feature.value] : chosen.filter((value) => value !== feature.value));
                                }}
                                aria-label={feature.label}
                                data-test={`pro-ai-offer-${feature.value}`}
                            />
                            <div className="min-w-0">
                                <p className="font-semibold text-ink dark:text-white">{feature.label}</p>
                                <ul role="list" className="mt-2 grid gap-1.5">
                                    {feature.does.map((line) => (
                                        <li key={line} className="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                            <CheckIcon className="h-lh w-4 shrink-0 text-savings-strong dark:text-savings" aria-hidden="true" />
                                            {line}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                    ))}
                </div>
                <ModalActions>
                    <Button variant="ghost" onClick={close} data-test="pro-ai-offer-not-now">Not now</Button>
                    <Button type="submit" variant="primary" data-test="pro-ai-offer-switch-on">Switch on</Button>
                </ModalActions>
            </form>
        </Modal>
    );
}
