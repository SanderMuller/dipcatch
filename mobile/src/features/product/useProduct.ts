import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { Alert } from 'react-native';
import { api } from '../../api/client';
import { ApiError, errorText } from '../../api/errors';
import { keptQuery } from '../../api/keptQuery';
import { queryClient } from '../../api/queryClient';
import type { ProductDetail } from '../../api/types';
import { sessionNumber } from '../../auth/session';
import { t } from '../../i18n';
import { forgetProduct, keepProduct } from '../products/useProducts';

function isGone(error: unknown): boolean {
    return error instanceof ApiError && error.code === 'not_found';
}

/** Null is a product that no longer exists. It is kept as an answer, so it does not come back without a connection. */
export function useProduct(id: string) {
    return useQuery(
        keptQuery(`product/${id}`, async (signal): Promise<ProductDetail | null> => {
            const session = sessionNumber();

            try {
                return await api.product(id, signal);
            } catch (error) {
                if (!isGone(error)) {
                    throw error;
                }

                if (session === sessionNumber()) {
                    forgetProduct(id);
                }

                return null;
            }
        }),
    );
}

/** Not kept on the phone: a range can hold a year of prices. */
export function useHistory(id: string, range: string) {
    return useQuery({
        queryKey: ['history', id, range],
        queryFn: ({ signal }) => api.history(id, range, signal),
        placeholderData: keepPreviousData,
    });
}

export interface Change {
    /** Which button is busy. */
    name: string;
    run: () => Promise<ProductDetail>;
}

/** Any change that answers with the product as it is now. */
export function useProductChange(id: string) {
    return useMutation({
        mutationFn: async ({ run }: Change): Promise<ProductDetail> => {
            const session = sessionNumber();
            const product = await run();
            await keepProduct(product, session);

            return product;
        },
        onError: (error) => failed(id, error),
    });
}

export function failed(id: string, error: Error): void {
    Alert.alert(t('state.failed'), errorText(error));

    if (isGone(error)) {
        // The product or the shop was deleted elsewhere: show what is left.
        void queryClient.invalidateQueries({ queryKey: ['product', id] });
    }
}
