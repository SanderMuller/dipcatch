import * as Sentry from '@sentry/react-native';
import { config } from '../config';
import { scrubBreadcrumb, scrubEvent } from './scrub';

/** Crash reports only: no traces, no logs, no screenshots and nothing about the user. */
export function startCrashReports(): void {
    if (config.sentryDsn === '') {
        return;
    }

    Sentry.init({
        dsn: config.sentryDsn,
        environment: __DEV__ ? 'development' : 'production',
        sendDefaultPii: false,
        // No trace headers on requests to DipCatch.
        tracePropagationTargets: [],
        beforeBreadcrumb: scrubBreadcrumb,
        beforeSend: scrubEvent,
    });
}

export function reportCrash(error: unknown): void {
    Sentry.captureException(error);
}
