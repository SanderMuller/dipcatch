import { useMutation } from '@tanstack/react-query';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Text } from '../../ui/Text';
import { openAlertSettings, turnOnAlerts, usePhoneAlerts } from './phoneAlerts';

/** Whether this phone gets alerts, and the way to change it. `onlyWhenOff` is for a screen about something else. */
export function PhoneAlertsCard({ onlyWhenOff = false }: { onlyWhenOff?: boolean }) {
    const { data: alerts, isError, isFetching, refetch } = usePhoneAlerts();
    const turnOn = useMutation({ mutationFn: turnOnAlerts });

    if (onlyWhenOff && (alerts === undefined || alerts.on)) {
        return null;
    }

    if (isError || turnOn.isError) {
        return (
            <Card>
                <Text size="heading">{t('push.title')}</Text>
                <Text accessibilityLiveRegion="polite">{t('push.failed')}</Text>
                <Button
                    kind="secondary"
                    label={t('action.tryAgain')}
                    spokenLabel={t('push.tryAgain')}
                    busy={isFetching}
                    onPress={() => {
                        turnOn.reset();
                        void refetch();
                    }}
                />
            </Card>
        );
    }

    if (alerts === undefined) {
        return (
            <Card>
                <Text size="heading">{t('push.title')}</Text>
                <Text color="muted">{t('push.checking')}</Text>
            </Card>
        );
    }

    if (alerts.on) {
        return (
            <Card>
                <Text size="heading">{t('push.title')}</Text>
                <Text>{t('push.on')}</Text>
                <Button kind="secondary" label={t('push.change')} onPress={() => void openAlertSettings()} />
            </Card>
        );
    }

    return (
        <Card>
            <Text size="heading">{t('push.off')}</Text>
            <Text color="muted">{t(alerts.canAsk ? 'push.offText' : 'push.blocked')}</Text>
            <Button
                label={t(alerts.canAsk ? 'push.turnOn' : 'push.openSettings')}
                busy={turnOn.isPending}
                onPress={() => turnOn.mutate(alerts)}
            />
        </Card>
    );
}
