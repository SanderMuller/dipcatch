import { useForm } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Switch } from '@/components/ui/Choice';
import { Text, TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { SubSection } from './SubSection';

export function UsageTracking({ allowed }: { allowed: boolean }): ReactElement {
    const form = useForm({ usage_tracking: allowed });

    return (
        <SubSection heading="Privacy" subheading="Which pages you open in DipCatch, so we can see which features people use and where they get stuck">
            <form
                className="w-full space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch(route('profile.usage-tracking'), { preserveScroll: true });
                }}
            >
                <Switch
                    checked={form.data.usage_tracking}
                    onChange={(checked) => {
                        form.setData('usage_tracking', checked);
                    }}
                    label="Use my visits to improve DipCatch"
                    description="We keep the pages you open for 90 days, linked to your account, and use them only to improve DipCatch. Switch this off and we unlink the visits we have and stop linking new ones."
                    data-test="usage-tracking"
                />
                <Text><TextLink href={route('privacy')} external>Read how we count visits</TextLink></Text>
                <Button variant="primary" type="submit" loading={form.processing}>Save</Button>
            </form>
        </SubSection>
    );
}
