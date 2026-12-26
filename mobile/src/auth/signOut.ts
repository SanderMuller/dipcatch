import { api } from '../api/client';
import { endSession, sessionNumber } from './session';

/** Signing out always works on the phone. Without a connection the token stays valid on the server until it expires. */
export async function signOut(): Promise<void> {
    const session = sessionNumber();

    try {
        await api.revokeToken();
    } catch {
        // Offline, or signed out by the server already.
    }

    endSession({ byServer: false, session });
}
