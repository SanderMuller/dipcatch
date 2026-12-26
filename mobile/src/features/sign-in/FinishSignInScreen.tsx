import { useMutation } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect } from 'react';
import { errorText } from '../../api/errors';
import { finishSignIn, type Redirect } from '../../auth/signIn';
import { t } from '../../i18n';
import { Screen } from '../../ui/Screen';
import { Failed, Loading } from '../../ui/states';

/** Where the website's redirect arrives, also when the app was closed in the meantime. */
export function FinishSignInScreen() {
    const { code, state, error } = useLocalSearchParams() as Redirect;
    const { mutate, isError, error: failure } = useMutation({
        mutationFn: finishSignIn,
        onSuccess: (result) => router.replace(result === 'refused' ? '/sign-in?refused=1' : '/'),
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
