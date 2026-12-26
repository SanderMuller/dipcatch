import { router, Stack } from 'expo-router';
import { useEffect, useState } from 'react';
import { Keyboard, View } from 'react-native';
import { isSignedIn } from '../../auth/session';
import { t } from '../../i18n';
import { keepShare, takeShare } from '../../links/incomingShare';
import { typedLink } from '../../links/shopLink';
import { keepScreen } from '../../links/waitingScreen';
import { Button } from '../../ui/Button';
import { Notice } from '../../ui/Notice';
import { Screen } from '../../ui/Screen';
import { Text } from '../../ui/Text';
import { TextField } from '../../ui/TextField';
import { space } from '../../ui/theme';
import { askOnceForAlerts } from '../push/phoneAlerts';
import { AddFlow } from './addFlow';
import { Step } from './Step';

/** The shortest name the server searches: `SearchProductsRequest::MIN_LENGTH`. */
const SHORTEST_NAME = 3;

interface Props {
    /** The product to add a shop to. */
    productId: string | null;
    /** Which share opened this screen. */
    share: string | null;
}

export function AddScreen({ productId, share }: Props) {
    const [flow] = useState(() => new AddFlow(productId));
    const state = flow.state.use();
    const [shared] = useState(() => (share === null ? null : takeShare(share)));
    const sharedLink = shared?.link ?? null;
    const [text, setText] = useState(sharedLink ?? '');
    const [problem, setProblem] = useState<'add.noLink' | 'add.tooShort' | null>(
        shared !== null && sharedLink === null ? 'add.noLink' : null,
    );

    useEffect(() => {
        if (sharedLink !== null) {
            void flow.openLink(sharedLink);
        }
    }, [flow, sharedLink]);

    useEffect(
        () => () => {
            // The session ended under this screen: signing in again leads back to the page.
            if (!isSignedIn() && flow.page !== null) {
                keepScreen(keepShare(flow.page, productId));
            }

            flow.cancel();
        },
        [flow, productId],
    );

    useEffect(() => {
        if (state.kind !== 'saved') {
            return;
        }

        if (productId === null) {
            router.replace(`/product/${state.productId}`);
            void askOnceForAlerts();
        } else {
            router.back();
        }
    }, [state, productId]);

    function start(): void {
        // The keyboard's own button works on while a product is being saved.
        if (state.kind === 'working') {
            return;
        }

        const link = typedLink(text);
        const name = text.trim();

        if (link === null && name.length < SHORTEST_NAME) {
            setProblem('add.tooShort');

            return;
        }

        Keyboard.dismiss();
        setProblem(null);
        void (link === null ? flow.search(name) : flow.openLink(link));
    }

    return (
        <Screen underAppBar>
            <Stack.Screen options={{ title: t(productId === null ? 'add.title' : 'add.shopTitle') }} />
            <TextField
                label={t('add.field')}
                value={text}
                onChangeText={setText}
                autoCapitalize="none"
                autoCorrect={false}
                returnKeyType="go"
                onSubmitEditing={start}
            />
            <Button label={t('add.go')} disabled={text.trim() === '' || state.kind === 'working'} onPress={start} />
            {problem !== null && <Notice text={t(problem)} />}
            {state.kind === 'start' && (
                <Text size="small" color="muted">
                    {t('add.hint')}
                </Text>
            )}
            <View accessibilityLiveRegion="polite" style={{ gap: space.m }}>
                <Step state={state} flow={flow} />
            </View>
        </Screen>
    );
}
