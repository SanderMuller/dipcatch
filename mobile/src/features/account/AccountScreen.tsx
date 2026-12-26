import { useState } from 'react';
import { Alert, View } from 'react-native';
import type { Account } from '../../api/types';
import { signOut } from '../../auth/signOut';
import { config } from '../../config';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';
import { useAccount } from './useAccount';

export function AccountScreen() {
    const account = useAccount();
    const [signingOut, setSigningOut] = useState(false);

    function askToSignOut(): void {
        Alert.alert(t('account.signOut'), t('account.signOutQuestion'), [
            { text: t('action.cancel'), style: 'cancel' },
            {
                text: t('account.signOut'),
                onPress: () => {
                    setSigningOut(true);
                    void signOut();
                },
            },
        ]);
    }

    return (
        <Screen title={t('tab.account')} refreshing={account.isRefetching} onRefresh={() => void account.refetch()}>
            <Answer query={account} stale="stale.details">
                {(data) => <Details account={data} />}
            </Answer>
            <Button kind="secondary" label={t('account.signOut')} busy={signingOut} onPress={askToSignOut} />
            <Text size="small" color="muted">
                {t('account.version', { version: config.version })}
            </Text>
        </Screen>
    );
}

function Details({ account }: { account: Account }) {
    const { products_used: used, products_max: max } = account.limits;

    return (
        <Card>
            <View>
                <Text size="heading">{account.name}</Text>
                <Text color="muted">{account.email}</Text>
            </View>
            <Fact name={t('account.plan')} value={t(account.plan === 'pro' ? 'account.pro' : 'account.free')} />
            <Fact name={t('account.products')} value={max === null ? String(used) : t('account.productsOf', { used, max })} />
        </Card>
    );
}

function Fact({ name, value }: { name: string; value: string }) {
    return (
        <View accessible style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', gap: space.s }}>
            <Text color="muted">{name}</Text>
            <Text size="strong">{value}</Text>
        </View>
    );
}
