import { useMutation } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect } from 'react';
import { errorText } from '../../api/errors';
import { finishSignIn, type Redirect } from '../../auth/signIn';
import { t } from '../../i18n';
import { takeWaitingScreen } from '../../links/waitingScreen';
import { Screen } from '../../ui/Screen';
import { Failed, Loading } from '../../ui/states';

/** Where the website's redirect arrives, also when the app was closed in the meantime. */
export function FinishSignInScreen() {
    const { code, state, error } = useLocalSearchParams() as Redirect;
    const { mutate, isError, error: failure } = useMutation({
        mutationFn: finishSignIn,
        onSuccess: (result) => {
            if (result === 'refused') {
                router.replace('/sign-in?refused=1');
            } else {
                // An old redirect changes nothing: the screen that is waiting keeps waiting for the right one.
                router.replace((result === 'signedIn' ? takeWaitingScreen() : null) ?? '/', { withAnchor: true });
            }
        },
    });

    useEffect(() => mutate({ code, state, error }), [mutate, code, state, error]);

    return (
        <Screen centered>
            {isError ? (
                <Failed text={errorText(failure)} onRetry={() => mutate({ code, state, error })} />
            ) : (
                <Loading label={t('signIn.finishing')} />
            )}
        </Screen>
    );
}
