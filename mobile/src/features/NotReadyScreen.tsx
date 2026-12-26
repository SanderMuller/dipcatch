import { t, type TextKey } from '../i18n';
import { Screen } from '../ui/Screen';
import { Text } from '../ui/Text';

/** Holds the place of a tab until its phase of the plan. */
export function NotReadyScreen({ title }: { title: TextKey }) {
    return (
        <Screen title={t(title)}>
            <Text color="muted">{t('screen.notReady')}</Text>
        </Screen>
    );
}
