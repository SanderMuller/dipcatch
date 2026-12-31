import { ArrowPathIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { ShopPreviewDetails } from '@/components/shop/ShopPreviewDetails';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Card } from '@/components/ui/Card';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { ShopPreview } from '@/types/add-shop';

export type PreviewFields = { title: string; imageUrl: string };

type Props = {
    preview: ShopPreview;
    draft: string;
    fields: PreviewFields;
    onChange: (fields: PreviewFields) => void;
    /** The page was read again, because the first reading was too old to save. */
    wasReadAgain: boolean;
    onReadAgain: () => void;
    onLimit: (message: string | null) => void;
    onStartOver: () => void;
};

/** What the shop's page says, with the name and photo to track it under. */
export function ConfirmPreview({ preview, draft, fields, onChange, wasReadAgain, onReadAgain, onLimit, onStartOver }: Props): ReactElement {
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const save = (): void => {
        // The server reads a preview once: a second one would fail, read the page again and offer a second product.
        if (saving) {
            return;
        }

        router.post(route('app.products.store'), { draft, title: fields.title, image_url: fields.imageUrl }, {
            replace: true,
            preserveState: true,
            onStart: () => {
                setSaving(true);
            },
            onFinish: () => {
                setSaving(false);
            },
            onError: (failed) => {
                setErrors(failed);
                onLimit(failed['limit'] ?? null);

                if (failed['draft'] !== undefined) {
                    onReadAgain();
                }
            },
        });
    };

    return (
        <Card className="space-y-4">
            {preview.existingProduct !== null && (
                <Callout variant="warning">
                    You already follow this link on <TextLink href={route('app.products.show', { product: preview.existingProduct.id })}>{preview.existingProduct.title}</TextLink>. You can still create a separate product for it.
                </Callout>
            )}
            {wasReadAgain && <Callout icon={ArrowPathIcon} data-test="preview-read-again">It was a while ago that we read this page, so we did it again. Check the price, then choose Next.</Callout>}

            <div className="@container">
                <ShopPreviewDetails preview={preview} />
            </div>

            <form
                className="space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
            >
                <Field label="Title" id="create-product-title" error={errors['title']}>
                    <Input
                        value={fields.title}
                        onValueChange={(title) => {
                            onChange({ ...fields, title });
                        }}
                        required
                    />
                </Field>
                <Field label="Image URL" id="create-product-image-url" error={errors['image_url']}>
                    <Input
                        type="url"
                        value={fields.imageUrl}
                        onValueChange={(imageUrl) => {
                            onChange({ ...fields, imageUrl });
                        }}
                    />
                </Field>

                <div className="flex gap-2">
                    <Button type="submit" variant="primary" aria-disabled={saving || undefined}>{saving ? 'Saving…' : 'Next'}</Button>
                    <Button onClick={onStartOver}>Start over</Button>
                </div>
            </form>
        </Card>
    );
}
