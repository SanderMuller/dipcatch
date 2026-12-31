import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { AlertAiHelp } from '@/components/alert/AlertSuggestion';
import { PackTarget } from '@/components/alert/PackTarget';
import { UnitTarget } from '@/components/alert/UnitTarget';
import type { AlertForm } from '@/components/alert/useAlertForm';
import { Button } from '@/components/ui/Button';
import { ErrorText } from '@/components/ui/Field';
import { Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { WizardStep } from '@/types/wizard';

export function AlertStep({ form, onGo }: { form: AlertForm; onGo: (step: WizardStep) => void }): ReactElement {
    const { alert, suggestion } = form;
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const hasSuggestion = alert.packs.length > 0 && suggestion !== null && (suggestion.checking || suggestion.unitTarget !== null);

    const save = (): void => {
        router.put(route('app.products.alert.update', { product: alert.productId }), form.payload(), {
            replace: true,
            preserveState: 'errors',
            preserveScroll: 'errors',
            onStart: () => {
                setSaving(true);
            },
            onFinish: () => {
                setSaving(false);
            },
            onError: setErrors,
        });
    };

    return (
        <form
            className="space-y-6"
            onSubmit={(event) => {
                event.preventDefault();
                save();
            }}
            data-test="wizard-alerts"
        >
            <Text className="max-w-[65ch]" data-test="tracking-versus-alert">We track every price either way. Your alert only decides when we notify you.</Text>

            <div className="max-w-2xl min-w-0 space-y-6">
                <h3 className="sr-only">Your price alert</h3>
                {alert.packs.length === 0
                    ? <PackTarget form={form} errors={errors} />
                    : <UnitTarget form={form} errors={errors} heading={false} />}

                {! hasSuggestion && suggestion !== null && (
                    <p className="max-w-[65ch] text-base/7 text-pretty text-zinc-600 sm:text-sm/6 dark:text-zinc-400" data-test="alert-suggestion-reason">{suggestion.reason}</p>
                )}

                <AlertAiHelp alert={alert} />
            </div>

            <ErrorText>{errors['alert_state']}</ErrorText>
            <div className="flex flex-wrap gap-2">
                <Button
                    onClick={() => {
                        onGo(2);
                    }}
                >
                    Back
                </Button>
                <Button type="submit" variant="primary" loading={saving} data-test="start-tracking">Start tracking</Button>
            </div>
        </form>
    );
}
