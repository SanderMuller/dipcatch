import { useMutation, useQuery } from '@tanstack/react-query';
import { api } from '../../api/client';
import { keptQuery } from '../../api/keptQuery';
import { queryClient } from '../../api/queryClient';
import { sessionNumber } from '../../auth/session';
import { writeCache } from '../../db/cache';

const accountQuery = keptQuery('me', api.account);

export function useAccount() {
    return useQuery(accountQuery);
}

/** Turns on the list of alerts, here and on the website. */
export function useKeepAlerts() {
    return useMutation({
        mutationFn: async () => {
            const session = sessionNumber();
            const account = await api.updateAccount({ store_alerts: true });
            await queryClient.cancelQueries({ queryKey: accountQuery.queryKey });

            if (session === sessionNumber()) {
                queryClient.setQueryData(accountQuery.queryKey, account);
                writeCache('me', account);
            }
        },
    });
}
