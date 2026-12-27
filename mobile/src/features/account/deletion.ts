import { authenticateAsync, getEnrolledLevelAsync, SecurityLevel } from 'expo-local-authentication';
import { api } from '../../api/client';
import { ApiError, errorText } from '../../api/errors';
import { endSession, sessionNumber } from '../../auth/session';
import { t } from '../../i18n';

/** The app gave up waiting, or something in between answered: the request may still have arrived. */
const NO_ANSWER = new Set(['offline', 'timeout', 'server_error']);

/** Fingerprint, face or PIN. A phone without a screen lock has nothing to ask. */
export async function isPhoneOwner(): Promise<boolean> {
    if ((await getEnrolledLevelAsync()) === SecurityLevel.NONE) {
        return true;
    }

    return (await authenticateAsync({ promptMessage: t('delete.unlock') })).success;
}

export async function deleteAccount(email: string): Promise<void> {
    const session = sessionNumber();
    await api.deleteAccount(email);
    endSession({ byServer: false, session });
}

/** Never says that the account still exists unless DipCatch said so. */
export function deletionFailure(error: unknown): string {
    if (!(error instanceof ApiError) || NO_ANSWER.has(error.code)) {
        return t('delete.noAnswer');
    }

    return `${errorText(error)} ${t('delete.stillExists')}`;
}
