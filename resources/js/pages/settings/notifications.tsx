import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Switch } from '@/components/ui/Choice';
import { SettingsSection } from '@/layouts/SettingsLayout';
import { subscribeToPush } from '@/lib/push';
import { route } from '@/lib/routes';
import type { NotificationPreferences } from '@/types/settings';

export default function Notifications({ preferences, vapidPublicKey }: { preferences: NotificationPreferences; vapidPublicKey: string }): ReactElement {
    const form = useForm(preferences);
    const [message, setMessage] = useState<string | null>(null);
    const [testing, setTesting] = useState(false);

    async function switchPush(on: boolean): Promise<void> {
        form.setData('notify_via_push', on);

        if (! on) {
            return;
        }

        const result = await subscribeToPush(vapidPublicKey);
        setMessage(result.message);

        if (! result.subscribed) {
            form.setData('notify_via_push', false);
        }
    }

    return (
        <SettingsSection heading="Notifications" subheading="How DipCatch tells you a price dropped">
            <form
                className="my-6 w-full space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch(route('notifications.update'), { preserveScroll: true });
                }}
            >
                <Switch
                    checked={form.data.notify_via_email}
                    onChange={(on) => {
                        form.setData('notify_via_email', on);
                    }}
                    label="One email a day"
                    description="One email per day at 09:00 in your local timezone, grouped by product."
                />
                <Switch
                    checked={form.data.notify_via_filament}
                    onChange={(on) => {
                        form.setData('notify_via_filament', on);
                    }}
                    label="In-app (bell) notifications"
                    description="Sent right away, one entry per drop."
                />
                <Switch
                    checked={form.data.notify_via_push}
                    onChange={(on) => {
                        void switchPush(on);
                    }}
                    label="Browser push notifications"
                    description="Needs permission from this browser."
                />
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="primary" type="submit" loading={form.processing}>Save</Button>
                    <Button
                        variant="ghost"
                        loading={testing}
                        onClick={() => {
                            router.post(route('notifications.test'), {}, {
                                preserveScroll: true,
                                onStart: () => {
                                    setTesting(true);
                                },
                                onFinish: () => {
                                    setTesting(false);
                                },
                            });
                        }}
                    >
                        Send a test notification
                    </Button>
                </div>
            </form>
            <div role="status" className="text-sm text-gray-500">{message !== null && <div className="mt-2">{message}</div>}</div>
        </SettingsSection>
    );
}
