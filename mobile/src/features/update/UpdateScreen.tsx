import { Linking } from 'react-native';
import { config } from '../../config';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Screen } from '../../ui/Screen';
import { Text } from '../../ui/Text';

async function openStore(): Promise<void> {
    try {
        await Linking.openURL(`market://details?id=${config.packageName}`);
    } catch {
        await Linking.openURL(`https://play.google.com/store/apps/details?id=${config.packageName}`);
    }
}

export function UpdateScreen() {
    return (
        <Screen centered>
            <Text size="title">{t('update.title')}</Text>
            <Text color="muted">{t('update.text')}</Text>
            <Button label={t('update.button')} onPress={() => void openStore()} />
        </Screen>
    );
}
