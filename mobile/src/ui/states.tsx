import type { UseQueryResult } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { ApiError, errorText } from '../api/errors';
import { formatMoment, t } from '../i18n';
import { Button } from './Button';
import { Notice } from './Notice';
import { Text } from './Text';
import { space, useColors } from './theme';

export function Loading({ label = t('state.loading') }: { label?: string }) {
    const colors = useColors();

    return (
        <View accessible accessibilityLabel={label} accessibilityLiveRegion="polite" style={{ padding: space.xl }}>
            <ActivityIndicator size="large" color={colors.brand} />
        </View>
    );
}

interface FailedProps {
    title?: string;
    text: string;
    onRetry: () => void;
}

export function Failed({ title = t('state.failed'), text, onRetry }: FailedProps) {
    return (
        <View accessibilityLiveRegion="polite" style={{ gap: space.m, paddingVertical: space.l }}>
            <Text size="heading">{title}</Text>
            <Text color="muted">{text}</Text>
            <Button kind="secondary" label={t('action.tryAgain')} onPress={onRetry} />
        </View>
    );
}

interface AnswerProps<T> {
    query: UseQueryResult<T>;
    /** What an old answer holds: "Offline. Prices from 14:05." */
    stale?: 'stale.prices' | 'stale.details';
    children: (data: T) => ReactNode;
}

/** The four states of a screen: loading, failed, an old answer with the reason, and the answer. */
export function Answer<T>({ query, stale = 'stale.prices', children }: AnswerProps<T>) {
    if (query.data === undefined) {
        return query.isError && !query.isFetching ? (
            <Failed text={errorText(query.error)} onRetry={() => void query.refetch()} />
        ) : (
            <Loading />
        );
    }

    // `failureReason` is there from the first failure, so the notice does not wait for the last retry.
    const failure = query.error ?? query.failureReason;
    const isOffline = failure instanceof ApiError && failure.code === 'offline';

    return (
        <>
            {failure !== null && (
                <Notice
                    text={`${isOffline ? t('stale.offline') : errorText(failure)} ${t(stale, {
                        time: formatMoment(new Date(query.dataUpdatedAt)),
                    })}`}
                >
                    <Button
                        kind="secondary"
                        label={t('action.tryAgain')}
                        busy={query.isFetching}
                        onPress={() => void query.refetch()}
                    />
                </Notice>
            )}
            {children(query.data)}
        </>
    );
}
