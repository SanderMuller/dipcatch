import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { Alert } from 'react-native';
import type { Account } from '../../api/types';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Notice } from '../../ui/Notice';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { TextField } from '../../ui/TextField';
import { deleteAccount, deletionFailure, isPhoneOwner } from './deletion';
import { useAccount } from './useAccount';

/** Three steps: what goes and what stays, the lock of the phone, and the address of the account. */
export function DeleteAccountScreen() {
    const account = useAccount();
    const unlock = useMutation({ mutationFn: isPhoneOwner });

    return (
        <Screen underAppBar>
            <Answer query={account} stale="stale.details">
                {(data) => (
                    <>
                        <Consequences account={data} />
                        {unlock.data === true ? (
                            <Confirmation />
                        ) : (
                            <>
                                {(unlock.isError || unlock.data === false) && <Notice text={t('delete.locked')} />}
                                <Button label={t('delete.continue')} busy={unlock.isPending} onPress={() => unlock.mutate()} />
                            </>
                        )}
                    </>
                )}
            </Answer>
        </Screen>
    );
}

function Consequences({ account }: { account: Account }) {
    const { manage_in_play: atGoogle, status } = account.billing;

    return (
        <Card>
            <Text size="heading">{t('delete.goes')}</Text>
            <Text>{t('delete.goesText')}</Text>
            <Text size="heading">{t('delete.stays')}</Text>
            <Text>{t('delete.staysText')}</Text>
            {atGoogle && <Text>{t('delete.play')}</Text>}
            {status.kind === 'website' && <Text>{t('delete.website')}</Text>}
            <Text size="strong">{t('delete.noWayBack')}</Text>
        </Card>
    );
}

function Confirmation() {
    const [email, setEmail] = useState('');
    const deletion = useMutation({
        mutationFn: deleteAccount,
        onSuccess: () => Alert.alert(t('delete.done'), t('delete.doneText')),
    });

    return (
        <Card>
            <TextField
                label={t('delete.email')}
                value={email}
                onChangeText={setEmail}
                editable={!deletion.isPending}
                autoCapitalize="none"
                autoCorrect={false}
                inputMode="email"
            />
            {deletion.isError && <Notice text={deletionFailure(deletion.error)} />}
            <Button
                label={t('delete.confirm')}
                busy={deletion.isPending}
                disabled={email.trim() === ''}
                onPress={() => deletion.mutate(email.trim())}
            />
        </Card>
    );
}
