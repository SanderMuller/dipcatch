import { useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { ErrorText } from '@/components/ui/Field';
import { cn } from '@/lib/cn';
import type { PackChoice } from '@/types/alert';
import type { AlertForm } from './useAlertForm';

/** The units `App\Support\OwnerPackSizeField` reads. */
const UNITS = ['g', 'kg', 'ml', 'l', 'pieces'];

const fieldClass = 'rounded-lg bg-white px-2.5 py-1.5 text-base/6 ring-1 ring-zinc-950/10 focus:outline-2 focus:-outline-offset-1 focus:outline-zinc-900 sm:text-sm/6 dark:bg-white/5 dark:ring-white/10 dark:focus:outline-white';

/**
 * The size the owner states for the chosen pack: "How much is in this pack?",
 * and "your size" with change and remove once stated. `ask` shows the field
 * before a size is stated: while no shop can be compared per unit. Saved at
 * once, by its own request, not by the form's save.
 */
export function OwnerPackSize({ form, pack, ask }: { form: AlertForm; pack: PackChoice; ask: boolean }): ReactElement {
    const [editing, setEditing] = useState(false);
    const [amount, setAmount] = useState('');
    const [unit, setUnit] = useState(form.alert.sizeUnit);
    const [error, setError] = useState<string | null>(null);
    const change = useRef<HTMLButtonElement>(null);

    const save = (value: string): void => {
        setError(null);
        form.savePackSize(pack.shopId, value, unit, (wrong) => {
            setError(wrong);

            if (wrong === null) {
                setEditing(false);
            }
        });
    };

    const edit = (): void => {
        setAmount(pack.ownerAmount ?? '');
        setUnit(pack.ownerUnit ?? form.alert.sizeUnit);
        setEditing(true);
    };

    const cancel = (): void => {
        setEditing(false);
        setError(null);
        window.setTimeout(() => {
            change.current?.focus();
        }, 0);
    };

    return (
        <div className="space-y-2" data-test="owner-pack-size">
            {pack.ownerSize !== null && ! editing && (
                <p className="text-base/7 text-zinc-600 sm:text-sm/6 dark:text-zinc-300" data-test="owner-pack-size-line">
                    <span>{pack.shopSays === null ? `Your size: ${pack.ownerSize}.` : `The shop now says ${pack.shopSays}; your size: ${pack.ownerSize}.`}</span>
                    <button ref={change} type="button" onClick={edit} className="ms-1 font-medium underline underline-offset-4" data-test="owner-pack-size-change">Change<span className="sr-only"> your size</span></button>
                    <button
                        type="button"
                        onClick={() => {
                            save('');
                        }}
                        className="ms-1 text-zinc-500 underline underline-offset-4 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                        data-test="owner-pack-size-remove"
                    >
                        Remove<span className="sr-only"> your size</span>
                    </button>
                </p>
            )}

            {(editing || (ask && pack.ownerSize === null)) && (
                <div>
                    <label htmlFor="owner-pack-size" className="text-base/7 font-medium text-zinc-900 sm:text-sm/6 dark:text-white">How much is in this pack?</label>
                    <p id="owner-pack-size-hint" className="max-w-[65ch] text-base/7 text-pretty text-zinc-500 sm:text-sm/6 dark:text-zinc-400">
                        Enter the number and pick the unit. It counts for this shop only, until the shop states a size itself.
                    </p>
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        <input
                            id="owner-pack-size"
                            type="text"
                            // Only on "Change": while the form asks for a size by itself, the focus stays where it was.
                            autoFocus={editing}
                            aria-describedby={error === null ? 'owner-pack-size-hint' : 'owner-pack-size-hint owner-pack-size-error'}
                            aria-invalid={error !== null || undefined}
                            inputMode="decimal"
                            value={amount}
                            onChange={(event) => {
                                setAmount(event.target.value);
                            }}
                            onKeyDown={(event) => {
                                // The form around it saves the alert.
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    save(amount);
                                }
                            }}
                            placeholder="660"
                            autoComplete="off"
                            className={cn(fieldClass, 'w-24 placeholder:text-zinc-500')}
                            data-test="owner-pack-size-input"
                        />
                        <select
                            aria-label="Unit"
                            value={unit}
                            onChange={(event) => {
                                setUnit(event.target.value);
                            }}
                            className={fieldClass}
                            data-test="owner-pack-size-unit"
                        >
                            {UNITS.map((name) => <option key={name} value={name}>{name}</option>)}
                        </select>
                        <Button
                            size="sm"
                            loading={form.savingPackSize}
                            onClick={() => {
                                save(amount);
                            }}
                            data-test="owner-pack-size-save"
                        >
                            Save size
                        </Button>
                        {editing && <Button size="sm" variant="ghost" onClick={cancel}>Cancel</Button>}
                    </div>
                    <ErrorText id="owner-pack-size-error" className="mt-2">{error}</ErrorText>
                </div>
            )}
        </div>
    );
}
