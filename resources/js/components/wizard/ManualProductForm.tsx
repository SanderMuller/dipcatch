import type { InertiaFormProps } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';

export type HandProduct = { title: string; image_url: string; currency: string };

type Props = {
    /** The page's, so what was typed is still there after a look at the link form. */
    form: InertiaFormProps<HandProduct>;
    onLimit: (message: string | null) => void;
    onUseLink: () => void;
};

/** A product filled in by hand, for a shop page DipCatch cannot read. */
export function ManualProductForm({ form, onLimit, onUseLink }: Props): ReactElement {
    return (
        <form
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();

                if (form.processing) {
                    return;
                }

                form.post(route('app.products.store-manual'), {
                    replace: true,
                    preserveState: true,
                    onError: (errors) => {
                        onLimit((errors as Record<string, string>)['limit'] ?? null);
                    },
                });
            }}
            data-test="manual-product-form"
        >
            <Text className="text-zinc-500! dark:text-zinc-400!">Use this when we could not read the shop page. You add the shop links in the next step.</Text>
            <Field label="Title" id="wizard-manual-title" error={form.errors.title}>
                <Input
                    value={form.data.title}
                    onValueChange={(value) => {
                        form.setData('title', value);
                    }}
                    required
                />
            </Field>
            <Field label="Image URL" error={form.errors.image_url}>
                <Input
                    type="url"
                    value={form.data.image_url}
                    onValueChange={(value) => {
                        form.setData('image_url', value);
                    }}
                />
            </Field>
            <Field label="Currency" description="Three-letter code, for example EUR." error={form.errors.currency}>
                <Input
                    value={form.data.currency}
                    onValueChange={(value) => {
                        form.setData('currency', value);
                    }}
                    maxLength={3}
                    required
                />
            </Field>

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" variant="primary" loading={form.processing}>Next</Button>
                <Button variant="ghost" onClick={onUseLink}>Paste a shop link instead</Button>
            </div>
        </form>
    );
}
