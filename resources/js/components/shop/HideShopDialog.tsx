import { router } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Modal, ModalActions } from '@/components/ui/Modal';
import { route } from '@/lib/routes';
import { useLast } from '@/lib/useLast';

export type ShopToHide = { host: string; name: string };

/** The question before "Don’t suggest {shop}". One for a whole list. */
export function HideShopDialog({ shop, onClose, only }: {
    /** Null keeps the dialog closed. */
    shop: ShopToHide | null;
    onClose: () => void;
    /** The page props that list suggested shops. */
    only: string[];
}): ReactElement {
    const shown = useLast(shop);
    const name = shown?.name ?? '';

    const hide = (): void => {
        router.post(route('app.hidden-shops.store'), { host: shown?.host ?? '' }, { only, preserveScroll: true, preserveState: true });
        onClose();
    };

    return (
        <Modal
            open={shop !== null}
            onClose={onClose}
            className="max-w-md"
            title={`Stop suggesting ${name}?`}
            description={`DipCatch won’t suggest ${name} on any of your products. Products you track there keep working. You can show it again in Settings, under Hidden shops.`}
            data-test="hide-shop-confirm"
        >
            <ModalActions>
                <Button variant="filled" onClick={onClose} data-test="hide-shop-cancel">Cancel</Button>
                <Button variant="primary" onClick={hide} data-test="hide-shop-confirm-button">Don’t suggest</Button>
            </ModalActions>
        </Modal>
    );
}
