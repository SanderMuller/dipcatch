import { Radio, RadioGroup } from '@headlessui/react';
import type { ReactElement } from 'react';
import { ErrorText } from '@/components/ui/Field';
import { cn } from '@/lib/cn';
import { choosePack, chosenPack, currencySymbol, money, targetOf, typeOwnPrice } from '@/lib/unitTarget';
import { OwnerPackSize } from './OwnerPackSize';
import type { AlertForm } from './useAlertForm';

export type AlertErrors = Partial<Record<string, string>>;

/**
 * The alert while no shop can be compared per unit: the price of the pack the
 * person buys, at the shop they pick. Only that shop's price is compared, so a
 * single bar elsewhere never meets a price meant for a 12-pack.
 */
export function PackTarget({ form, errors, className }: { form: AlertForm; errors: AlertErrors; className?: string | undefined }): ReactElement | null {
    const { alert, packs, choice } = form;
    const pack = chosenPack(packs, choice.packShopId);
    const price = targetOf(choice);

    if (pack === undefined) {
        return null;
    }

    return (
        <div className={cn('space-y-6', className)} data-test="pack-target">
            <div>
                <p id="pack-choice-question" tabIndex={-1} className="text-base/7 font-medium text-zinc-900 focus:outline-none sm:text-sm/6 dark:text-white">Which pack do you buy?</p>
                <RadioGroup
                    value={pack.shopId}
                    onChange={(shopId: string) => {
                        form.change(choosePack(choice, packs, shopId));
                    }}
                    aria-label="Which pack do you buy?"
                    className="mt-2 flex flex-wrap gap-2"
                >
                    {packs.map((option) => {
                        const isChosen = option.shopId === pack.shopId;

                        return (
                            <Radio
                                key={option.shopId}
                                value={option.shopId}
                                className={cn('cursor-pointer rounded-full px-3 py-1.5 text-base/6 tabular-nums ring-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:text-sm/6', isChosen ? 'bg-zinc-900 text-white ring-zinc-900 dark:bg-white dark:text-zinc-900 dark:ring-white' : 'bg-white text-zinc-700 ring-zinc-950/10 hover:ring-zinc-950/20 dark:bg-white/5 dark:text-zinc-200 dark:ring-white/10')}
                                data-test="pack-target-chip"
                            >
                                <span>{option.shop}</span>
                                {option.price !== null && <> <span className={isChosen ? 'opacity-60' : 'text-zinc-500 dark:text-zinc-400'}>· {money(option.price, alert.currency)}</span></>}
                            </Radio>
                        );
                    })}
                </RadioGroup>
            </div>

            <OwnerPackSize key={pack.shopId} form={form} pack={pack} ask />

            <div>
                <label htmlFor="pack-target-price" className="text-base/7 font-medium text-zinc-900 sm:text-sm/6 dark:text-white">Price for this pack</label>
                <p id="pack-target-price-hint" className="max-w-[65ch] text-base/7 text-pretty text-zinc-500 sm:text-sm/6 dark:text-zinc-400">
                    We compare this shop’s price until we know how much is in a pack. Then we turn this into a price per kilo, litre or piece.
                </p>
                <span className="relative mt-2 block w-36">
                    <span className="pointer-events-none absolute inset-y-0 start-2.5 flex items-center text-zinc-500 dark:text-zinc-400">{currencySymbol(alert.currency)}</span>
                    <input
                        id="pack-target-price"
                        aria-describedby={errors['unit_price_target'] === undefined ? 'pack-target-price-hint' : 'pack-target-price-hint pack-target-price-error'}
                        aria-invalid={errors['unit_price_target'] !== undefined || undefined}
                        type="text"
                        inputMode="decimal"
                        autoComplete="off"
                        name="pack_target_price"
                        value={choice.typed}
                        onChange={(event) => {
                            form.change(typeOwnPrice(choice, packs, event.target.value));
                        }}
                        className="w-full rounded-lg bg-white py-1.5 ps-7 pe-2 text-end text-base/6 tabular-nums ring-1 ring-zinc-950/10 focus:outline-2 focus:-outline-offset-1 focus:outline-zinc-900 sm:text-sm/6 dark:bg-white/5 dark:ring-white/10 dark:focus:outline-white"
                        data-test="pack-target-price"
                    />
                </span>
                <ErrorText id="pack-target-price-error" className="mt-2">{errors['unit_price_target']}</ErrorText>
                <ErrorText className="mt-2">{errors['pack_shop_id']}</ErrorText>
            </div>

            {/* One element for both: one that comes with its text is not announced. */}
            <p aria-live="polite" className={cn('text-base/7 sm:text-sm/6', price === null ? 'text-zinc-500 dark:text-zinc-400' : 'text-zinc-600 dark:text-zinc-300')} data-test={price === null ? 'pack-target-none' : 'pack-target-summary'}>
                {price === null
                    ? 'No target: we tell you when the price drops well under its usual price.'
                    : (
                        <>
                            Your alert: <strong className="rounded bg-yellow-100 px-1 font-semibold text-yellow-900 tabular-nums dark:bg-yellow-400/20 dark:text-yellow-200">{money(price, alert.currency)} or less at {pack.shop}</strong>
                            {pack.price !== null && <span className="tabular-nums"> Today: {money(pack.price, alert.currency)}.</span>}
                        </>
                    )}
            </p>
        </div>
    );
}
