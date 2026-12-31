import { useImperativeHandle, useRef } from 'react';
import type { ClipboardEvent, KeyboardEvent, ReactElement, Ref } from 'react';
import { ErrorText, Label } from '@/components/ui/Field';
import { inputClass } from '@/components/ui/Input';
import { cn } from '@/lib/cn';

const LENGTH = 6;

type Props = {
    value: string;
    onChange: (value: string) => void;
    error?: string | undefined;
    className?: string | undefined;
    ref?: Ref<{ focus: () => void }> | undefined;
};

/**
 * Six boxes for one code. Only the first is for password managers: they fill
 * the whole code into it, and it spreads over the rest.
 */
export function OneTimeCode({ value, onChange, error, className, ref }: Props): ReactElement {
    const boxes = useRef<Array<HTMLInputElement | null>>([]);

    function focus(index: number): void {
        const box = boxes.current[Math.max(0, Math.min(index, LENGTH - 1))];
        box?.focus();
        box?.select();
    }

    useImperativeHandle(ref, () => ({ focus: (): void => {
        focus(0);
    } }));

    function write(index: number, typed: string): void {
        const start = Math.min(index, value.length);
        onChange((value.slice(0, start) + typed + value.slice(start + typed.length)).slice(0, LENGTH));
        focus(start + typed.length);
    }

    function changed(index: number, text: string): void {
        const old = value[index] ?? '';
        const digits = text.replace(/\D/g, '');

        if (digits === '') {
            // Also after a letter, which leaves the digit that was there.
            if (text === '') {
                onChange(value.slice(0, index) + value.slice(index + 1));
            }

            return;
        }

        // A digit typed beside the one that was there takes its place.
        write(index, digits.length === 2 && old !== '' ? digits.replace(old, '') : digits);
    }

    function pressed(event: KeyboardEvent, index: number): void {
        if (event.key === 'Backspace' && (value[index] ?? '') === '') {
            event.preventDefault();
            onChange(value.slice(0, Math.max(0, index - 1)) + value.slice(index));
            focus(index - 1);
        }

        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            focus(event.key === 'ArrowLeft' ? index - 1 : index + 1);
        }
    }

    function pasted(event: ClipboardEvent, index: number): void {
        const digits = event.clipboardData.getData('text').replace(/\D/g, '');
        event.preventDefault();

        if (digits !== '') {
            write(digits.length >= LENGTH ? 0 : index, digits.slice(0, LENGTH));
        }
    }

    return (
        <div role="group" aria-labelledby="code-label" className={cn('grid justify-items-center gap-2', className)}>
            <Label id="code-label" htmlFor="code">Six-digit code</Label>
            <div className="flex items-center gap-2">
                {Array.from({ length: LENGTH }, (_, index) => (
                    <input
                        key={index}
                        ref={(box) => {
                            boxes.current[index] = box;
                        }}
                        type="text"
                        inputMode="numeric"
                        value={value[index] ?? ''}
                        aria-label={`Digit ${index + 1} of ${LENGTH}`}
                        aria-invalid={error === undefined ? undefined : true}
                        aria-describedby={error === undefined ? undefined : 'code-error'}
                        {...(index === 0 ? { id: 'code', name: 'code', autoComplete: 'one-time-code' } : { 'autoComplete': 'off', 'data-1p-ignore': '' })}
                        onFocus={(event) => {
                            event.target.select();
                        }}
                        onChange={(event) => {
                            changed(index, event.target.value);
                        }}
                        onKeyDown={(event) => {
                            pressed(event, index);
                        }}
                        onPaste={(event) => {
                            pasted(event, index);
                        }}
                        className={cn(inputClass, 'size-10 p-0 text-center')}
                    />
                ))}
            </div>
            <ErrorText id="code-error">{error}</ErrorText>
        </div>
    );
}
