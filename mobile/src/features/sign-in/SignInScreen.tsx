import { useState } from 'react';
import { Image, View } from 'react-native';
import { useSession } from '../../auth/session';
import { openSignIn } from '../../auth/signIn';
import { reportCrash } from '../../crash';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Notice } from '../../ui/Notice';
import { Screen } from '../../ui/Screen';
import { Text } from '../../ui/Text';
import { radius, space } from '../../ui/theme';

export function SignInScreen({ refused = false }: { refused?: boolean }) {
    const { endedByServer } = useSession();
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);

    async function open(): Promise<void> {
        setBusy(true);
        setFailed(false);

        try {
            await openSignIn();
        } catch (error) {
            reportCrash(error);
            setFailed(true);
        } finally {
            setBusy(false);
        }
    }

    return (
        <Screen centered>
            <View style={{ alignSelf: 'flex-start', padding: space.m, borderRadius: radius.card, backgroundColor: '#ffffff' }}>
                <Image
                    accessible={false}
                    source={require('../../../assets/images/logo.png')}
                    style={{ width: 48, height: 48 }}
                    resizeMode="contain"
                />
            </View>
            <Text size="title">{t('signIn.title')}</Text>
            <Text color="muted">{t('signIn.text')}</Text>
            {failed && <Notice text={t('signIn.failed')} />}
            {!failed && refused && <Notice text={t('signIn.refused')} />}
            {!failed && !refused && endedByServer && <Notice text={t('signIn.ended')} />}
            <Button label={t('signIn.button')} busy={busy} onPress={() => void open()} />
            <Text size="small" color="muted">
                {t('signIn.newAccount')}
            </Text>
        </Screen>
    );
}
