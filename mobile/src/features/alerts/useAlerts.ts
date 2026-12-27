import { useQuery } from '@tanstack/react-query';
import { api } from '../../api/client';
import { keptQuery } from '../../api/keptQuery';
import { queryClient } from '../../api/queryClient';

const alertsQuery = keptQuery('notifications', api.alerts);

export const alertsKey = alertsQuery.queryKey;

export function useAlerts() {
    return useQuery(alertsQuery);
}

/** All of them without `ids`. */
export async function markAsRead(ids?: string[]): Promise<void> {
    await api.readAlerts(ids);
    await queryClient.invalidateQueries({ queryKey: alertsKey });
}
