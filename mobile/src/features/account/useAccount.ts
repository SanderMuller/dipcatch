import { useMutation, useQuery } from '@tanstack/react-query';
import { api } from '../../api/client';
import { keptQuery } from '../../api/keptQuery';
import { queryClient } from '../../api/queryClient';
import type { Account, Billing } from '../../api/types';
import { sessionNumber } from '../../auth/session';
import { writeCache } from '../../db/cache';
import { refreshProducts } from '../products/useProducts';

const accountQuery = keptQuery('me', api.account);

export function useAccount() {
    return useQuery(accountQuery);
}

/** Fails when the account on the phone is not fresh and DipCatch cannot be reached. */
export function currentAccount(): Promise<Account> {
    return queryClient.fetchQuery(accountQuery);
}

/** Shows the new plan at once. The limits follow when the account loads again. */
export async function keepBilling(billing: Billing, session: number): Promise<void> {
    const known = queryClient.getQueryData<Account>(accountQuery.queryKey)?.billing;

    if (JSON.stringify(known) === JSON.stringify(billing)) {
        return;
    }

    await queryClient.cancelQueries({ queryKey: accountQuery.queryKey });

    if (session === sessionNumber()) {
        queryClient.setQueryData<Account>(accountQuery.queryKey, (account) => account && { ...account, billing });
        refreshProducts();
    }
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
