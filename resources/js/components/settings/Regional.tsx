import { useForm } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import type { Option } from '@/components/ui/Select';
import { route } from '@/lib/routes';
import type { RegionalPreferences } from '@/types/settings';
import { SubSection } from './SubSection';

export function Regional({ saved, timezones, countries }: { saved: RegionalPreferences; timezones: readonly string[]; countries: readonly Option[] }): ReactElement {
    const form = useForm(saved);

    return (
        <SubSection heading="Regional" subheading="The timezone your daily email follows, the country DipCatch finds shops in, and the currency new products start in">
            <form
                className="w-full space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch(route('profile.regional'), { preserveScroll: true });
                }}
            >
                <Field label="Timezone" error={form.errors.timezone}>
                    <Select
                        searchable
                        searchPlaceholder="Search time zones…"
                        options={timezones.map((timezone) => ({ value: timezone, label: timezone }))}
                        value={form.data.timezone}
                        onChange={(timezone) => {
                            form.setData('timezone', timezone);
                        }}
                    />
                </Field>
                <Field label="Country" description="Suggested shops are ones that sell to shoppers in this country." error={form.errors.country}>
                    <Select
                        searchable
                        searchPlaceholder="Search countries…"
                        options={countries}
                        value={form.data.country}
                        onChange={(country) => {
                            form.setData('country', country);
                        }}
                        data-test="country-select"
                    />
                </Field>
                <Field label="Default currency" error={form.errors.default_currency}>
                    <Input
                        name="default_currency"
                        value={form.data.default_currency}
                        onValueChange={(currency) => {
                            form.setData('default_currency', currency);
                        }}
                        maxLength={3}
                    />
                </Field>
                <Button variant="primary" type="submit" loading={form.processing}>Save</Button>
            </form>
        </SubSection>
    );
}
