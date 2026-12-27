import { useMutation } from '@tanstack/react-query';
import { router } from 'expo-router';
import { View } from 'react-native';
import { errorText } from '../../api/errors';
import type { AlertMessage } from '../../api/types';
import { formatMoment, t } from '../../i18n';
import { Badge } from '../../ui/Badge';
import { Button } from '../../ui/Button';
import { Notice } from '../../ui/Notice';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';
import { useAccount, useKeepAlerts } from '../account/useAccount';
import { ProductRow } from '../products/ProductRow';
import { PhoneAlertsCard } from '../push/PhoneAlertsCard';
import { markAsRead, useAlerts } from './useAlerts';

export function AlertsScreen() {
    const alerts = useAlerts();
    const readAll = useMutation({ mutationFn: () => markAsRead() });

    return (
        <Screen title={t('tab.alerts')} refreshing={alerts.isRefetching} onRefresh={() => void alerts.refetch()}>
            <PhoneAlertsCard onlyWhenOff />
            <NotKept />
            <Answer query={alerts} stale="stale.details">
                {({ unread_count: unread, notifications }) => (
                    <>
                        {unread > 0 && (
                            <Button
                                kind="secondary"
                                label={t('alerts.readAll')}
                                busy={readAll.isPending}
                                onPress={() => readAll.mutate()}
                            />
                        )}
                        {readAll.isError && <Notice text={errorText(readAll.error)} />}
                        {notifications.length === 0 && <Empty />}
                        {notifications.map((alert) => (
                            <AlertRow key={alert.id} alert={alert} />
                        ))}
                    </>
                )}
            </Answer>
        </Screen>
    );
}

/** The account does not keep its alerts, so none would ever show here. */
function NotKept() {
    const account = useAccount();
    const keep = useKeepAlerts();

    if (account.data?.store_alerts !== false) {
        return null;
    }

    return (
        <Notice text={keep.isError ? errorText(keep.error) : t('alerts.notKept')}>
            <Button kind="secondary" label={t('alerts.keep')} busy={keep.isPending} onPress={() => keep.mutate()} />
        </Notice>
    );
}

function AlertRow({ alert }: { alert: AlertMessage }) {
    function open(): void {
        if (alert.unread) {
            // Without a connection it stays new, and the next tap tries again.
            markAsRead([alert.id]).catch(() => {});
        }

        if (alert.product_id !== null) {
            router.push(`/product/${alert.product_id}`);
        }
    }

    return (
        <ProductRow title={alert.title} imageUrl={alert.image_url} onPress={open}>
            {alert.price_text !== null && <Text size="strong">{alert.price_text}</Text>}
            {alert.body !== null && <Text size="small">{alert.body}</Text>}
            {alert.detail_text !== null && (
                <Text size="small" color="muted">
                    {alert.detail_text}
                </Text>
            )}
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: space.s }}>
                {alert.unread && <Badge good text={t('alerts.new')} />}
                {alert.at !== null && (
                    <Text size="small" color="muted">
                        {formatMoment(new Date(alert.at))}
                    </Text>
                )}
            </View>
        </ProductRow>
    );
}

function Empty() {
    return (
        <View style={{ gap: space.s, paddingVertical: space.l }}>
            <Text size="heading">{t('alerts.empty')}</Text>
            <Text color="muted">{t('alerts.emptyText')}</Text>
        </View>
    );
}
