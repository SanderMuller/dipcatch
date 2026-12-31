import { router, useForm, usePage } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { DeleteAccount } from '@/components/settings/DeleteAccount';
import { Regional } from '@/components/settings/Regional';
import { UsageTracking } from '@/components/settings/UsageTracking';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import type { Option } from '@/components/ui/Select';
import { Text } from '@/components/ui/Text';
import { SettingsSection } from '@/layouts/SettingsLayout';
import { route } from '@/lib/routes';
import type { RegionalPreferences } from '@/types/settings';
import type { AuthUser } from '@/types/generated';

type Props = {
    emailVerified: boolean;
    regional: RegionalPreferences;
    timezones: string[];
    countries: Option[];
    usageTracking: boolean;
};

export default function Profile({ emailVerified, regional, timezones, countries, usageTracking }: Props): ReactElement | null {
    const { user } = usePage().props.auth;

    if (user === null) {
        return null;
    }

    return (
        <SettingsSection heading="Profile" subheading="Update your name and email address">
            <NameAndEmail user={user} emailVerified={emailVerified} />
            <Regional saved={regional} timezones={timezones} countries={countries} />
            <UsageTracking allowed={usageTracking} />
            {emailVerified && <DeleteAccount email={user.email} />}
        </SettingsSection>
    );
}

function NameAndEmail({ user, emailVerified }: { user: AuthUser; emailVerified: boolean }): ReactElement {
    const form = useForm({ name: user.name, email: user.email, current_password: '' });
    const changesEmail = form.data.email.toLowerCase() !== user.email.toLowerCase();

    return (
        <form
            className="my-6 w-full space-y-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(route('profile.update'), {
                    preserveScroll: true,
                    onFinish: () => {
                        form.setData('current_password', '');
                    },
                });
            }}
        >
            <Field label="Name" id="name" error={form.errors.name}>
                <Input
                    name="name"
                    value={form.data.name}
                    onValueChange={(name) => {
                        form.setData('name', name);
                    }}
                    required
                    autoFocus
                    autoComplete="name"
                />
            </Field>
            <div>
                <Field label="Email" id="email" error={form.errors.email}>
                    <Input
                        name="email"
                        type="email"
                        value={form.data.email}
                        onValueChange={(email) => {
                            form.setData('email', email);
                        }}
                        required
                        autoComplete="email"
                    />
                </Field>
                {! emailVerified && (
                    <Text className="mt-4">
                        Your email address is unverified.{' '}
                        <button
                            type="button"
                            className="cursor-pointer text-sm font-medium text-accent-content underline decoration-accent-content/20 underline-offset-[6px] hover:decoration-current"
                            onClick={() => {
                                router.post(route('profile.verification'), {}, { preserveScroll: true });
                            }}
                        >
                            Send the email again.
                        </button>
                    </Text>
                )}
            </div>
            {changesEmail && (
                <Field label="Current password" id="current_password" description="Needed to change your email address." error={form.errors.current_password}>
                    <Input
                        name="current_password"
                        type="password"
                        value={form.data.current_password}
                        onValueChange={(password) => {
                            form.setData('current_password', password);
                        }}
                        autoComplete="current-password"
                    />
                </Field>
            )}
            <Button variant="primary" type="submit" loading={form.processing}>Save</Button>
        </form>
    );
}
