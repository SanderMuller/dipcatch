import { router } from 'expo-router';
import { useState } from 'react';
import { Alert, View } from 'react-native';
import type { Account } from '../../api/types';
import { sessionNumber } from '../../auth/session';
import { signOut } from '../../auth/signOut';
import { config } from '../../config';
import { waitingChanges } from '../../db/outbox';
import { t } from '../../i18n';
import { openLink, openPage } from '../../links/openLink';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';
import { canGetPro, PlanStatus } from '../billing/PlanStatus';
import { PhoneAlertsCard } from '../push/PhoneAlertsCard';
import { sendWaitingChanges } from '../shoppingList/sync';
import { useAccount } from './useAccount';

export function AccountScreen() {
    const account = useAccount();
    const [signingOut, setSigningOut] = useState(false);
    const supportEmail = account.data?.support_email ?? null;

    function askToSignOut(): void {
        Alert.alert(t('account.signOut'), t('account.signOutQuestion'), [
            { text: t('action.cancel'), style: 'cancel' },
            {
                text: t('account.signOut'),
                onPress: () => {
                    setSigningOut(true);
                    const session = sessionNumber();
                    void sendWaitingChanges().finally(() => session === sessionNumber() && signOutOrAsk());
                },
            },
        ]);
    }

    function signOutOrAsk(): void {
        const count = new Set(waitingChanges().map((change) => change.product_id)).size;

        if (count === 0) {
            void signOut();

            return;
        }

        const question = count === 1 ? t('account.signOutWaitingOne') : t('account.signOutWaiting', { count });

        Alert.alert(
            t('account.signOut'),
            question,
            [
                { text: t('action.cancel'), style: 'cancel', onPress: () => setSigningOut(false) },
                { text: t('account.signOut'), style: 'destructive', onPress: () => void signOut() },
            ],
            { onDismiss: () => setSigningOut(false) },
        );
    }

    return (
        <Screen title={t('tab.account')} refreshing={account.isRefetching} onRefresh={() => void account.refetch()}>
            <Answer query={account} stale="stale.details">
                {(data) => <Details account={data} />}
            </Answer>
            <PhoneAlertsCard />
            <Card>
                {supportEmail !== null && (
                    <Button kind="secondary" label={t('account.help')} onPress={() => void askForHelp(supportEmail)} />
                )}
                <Button kind="secondary" label={t('account.privacy')} onPress={() => void openPage('privacy')} />
                <Button kind="secondary" label={t('account.terms')} onPress={() => void openPage('terms-of-service')} />
            </Card>
            <Button kind="secondary" label={t('account.signOut')} busy={signingOut} onPress={askToSignOut} />
            <Button kind="secondary" label={t('account.delete')} disabled={signingOut} onPress={() => router.push('/delete-account')} />
            <Text size="small" color="muted">
                {t('account.version', { version: config.version })}
            </Text>
        </Screen>
    );
}

function askForHelp(address: string): Promise<void> {
    return openLink(`mailto:${address}`, t('account.helpFailed', { address }));
}

function Details({ account }: { account: Account }) {
    const { products_used: used, products_max: max } = account.limits;
    const { kind } = account.billing.status;
    const showsPro = kind === 'free' ? canGetPro(account.billing) : kind !== 'blocked';

    return (
        <Card>
            <View>
                <Text size="heading">{account.name}</Text>
                <Text color="muted">{account.email}</Text>
            </View>
            <Fact name={t('account.plan')} value={t(account.plan === 'pro' ? 'account.pro' : 'account.free')} />
            <Fact name={t('account.products')} value={max === null ? String(used) : t('account.productsOf', { used, max })} />
            {kind !== 'free' && <PlanStatus account={account} />}
            {showsPro && <Button kind="secondary" label={t('pro.see')} onPress={() => router.push('/pro')} />}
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
