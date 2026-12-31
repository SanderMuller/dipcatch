import type { ReactElement } from 'react';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';

/** Tells a password manager which account the password or code beside it belongs to. */
export function UsernameField({ email }: { email: string }): ReactElement {
    return (
        <Field label="Email" id="username">
            <Input name="username" type="email" value={email} autoComplete="username" readOnly />
        </Field>
    );
}
