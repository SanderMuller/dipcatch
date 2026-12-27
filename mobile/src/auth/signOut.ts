import { api } from '../api/client';
import { leavePhone } from '../features/push/phoneAlerts';
import { endSession, sessionNumber } from './session';

/** Signing out always works on the phone. Without a connection the token stays valid on the server until it expires. */
export async function signOut(): Promise<void> {
    const session = sessionNumber();
    await leavePhone();

    // The server can end the session in the meantime, and somebody can sign in again.
    if (session !== sessionNumber()) {
        return;
    }

    try {
        await api.revokeToken();
    } catch {
        // Offline, or signed out by the server already.
    }

    endSession({ byServer: false, session });
}
