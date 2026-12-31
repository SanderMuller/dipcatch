import { useForm } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { Button } from '@/components/ui/Button';
import type { ButtonVariant } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Modal, ModalActions } from '@/components/ui/Modal';

type Props = {
    open: boolean;
    onClose: () => void;
    title: string;
    description: string;
    method: 'post' | 'delete';
    url: string;
    passwordId: string;
    submitLabel: string;
    submitVariant: ButtonVariant;
    /** Above the password. */
    children?: ReactNode;
    onSubmit?: () => void;
};

/** Asks for the password before something that cannot be undone. */
export function PasswordDialog({ open, onClose, title, description, method, url, passwordId, submitLabel, submitVariant, children, onSubmit }: Props): ReactElement {
    const form = useForm({ password: '' });

    function close(): void {
        form.setData('password', '');
        form.clearErrors();
        onClose();
    }

    return (
        <Modal open={open} onClose={close} title={title} description={description}>
            <form
                method="POST"
                className="space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (form.processing) {
                        return;
                    }

                    onSubmit?.();
                    form.submit(method, url, {
                        preserveScroll: true,
                        onSuccess: close,
                        onError: () => {
                            form.setData('password', '');
                        },
                    });
                }}
            >
                {children}
                <Field label="Password" id={passwordId} error={form.errors.password}>
                    <Input
                        name="password"
                        type="password"
                        value={form.data.password}
                        onValueChange={(password) => {
                            form.setData('password', password);
                        }}
                        autoComplete="current-password"
                    />
                </Field>
                <ModalActions>
                    <Button variant="filled" onClick={close}>Cancel</Button>
                    <Button variant={submitVariant} type="submit" loading={form.processing}>{submitLabel}</Button>
                </ModalActions>
            </form>
        </Modal>
    );
}
