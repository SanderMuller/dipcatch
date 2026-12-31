import { InformationCircleIcon } from '@heroicons/react/24/outline';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { ProHint } from '@/components/shell/Pro';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Field } from '@/components/ui/Field';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Input } from '@/components/ui/Input';
import { Modal } from '@/components/ui/Modal';
import { Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { Sharing } from '@/types/product-page';

/** The public link of a product: create, replace or withdraw it. */
export function SharingDialog({ productId, sharing, open, onClose }: { productId: string; sharing: Sharing; open: boolean; onClose: () => void }): ReactElement {
    const [message, setMessage] = useState<string | null>(null);
    const [sending, setSending] = useState(false);

    const options = {
        only: ['sharing'],
        preserveScroll: true,
        preserveState: true,
        onStart: (): void => {
            setSending(true);
        },
        onFinish: (): void => {
            setSending(false);
        },
        onFlash: (flash: { message?: string }): void => {
            setMessage(flash.message ?? null);
        },
    };

    const create = (): void => {
        router.post(route('app.products.share-link.store', { product: productId }), {}, options);
    };

    const replace = (url: string): void => {
        if (window.confirm('Replace the link? The current one stops working immediately.')) {
            router.put(route('app.products.share-link.update', { product: productId }), { url }, options);
        }
    };

    const stop = (url: string): void => {
        if (window.confirm('Stop sharing? The link stops working for everyone.')) {
            router.delete(route('app.products.share-link.destroy', { product: productId }), { ...options, data: { url } });
        }
    };

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="Public sharing"
            description="Anyone with the link sees the product, its prices and the shops. Your notes, the add-shop form and everything about your account stay private."
            data-test="sharing-dialog"
        >
            {/* Always in the DOM: a live region inserted with its text is not announced. */}
            <div role="status" aria-live="polite" className={message === null ? 'sr-only' : undefined}>
                {message !== null && <Callout icon={InformationCircleIcon}>{message}</Callout>}
            </div>
            <FocusRegion className="space-y-6">
                <LinkState sharing={sharing} sending={sending} onCreate={create} onReplace={replace} onStop={stop} />
            </FocusRegion>
        </Modal>
    );
}

function LinkState({ sharing: { url, canShare }, sending, onCreate, onReplace, onStop }: {
    sharing: Sharing;
    sending: boolean;
    onCreate: () => void;
    onReplace: (url: string) => void;
    onStop: (url: string) => void;
}): ReactElement {
    if (url !== null) {
        return (
            <>
                <Field label="Public link">
                    <Input name="share-url" value={url} readOnly copyable className="font-mono" autoComplete="off" data-1p-ignore="" />
                </Field>
                <div className="flex flex-wrap gap-2 border-t border-zinc-950/5 pt-4 dark:border-white/10">
                    <Button size="sm" loading={sending} onClick={() => {
                        onReplace(url);
                    }}>Replace link</Button>
                    <Button size="sm" variant="danger" loading={sending} onClick={() => {
                        onStop(url);
                    }}>Stop sharing</Button>
                </div>
                <Text size="sm" className="text-zinc-500">A preview someone already has can stay visible for a while after you stop sharing.</Text>
            </>
        );
    }

    if (! canShare) {
        return <ProHint data-test="sharing-pro-hint">Share a product page with its prices and shops, for a friend or a group chat. Public links are part of Pro.</ProHint>;
    }

    return (
        <>
            <Text>This product has no public link yet.</Text>
            <Button size="sm" variant="primary" className="rounded-full!" loading={sending} onClick={onCreate}>Create a public link</Button>
        </>
    );
}
