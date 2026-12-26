import { useEffect, useState } from 'react';
import { View } from 'react-native';
import type { ApiError } from '../../api/errors';
import { errorText } from '../../api/errors';
import type { Account } from '../../api/types';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';
import { useAccount } from '../account/useAccount';
import type { AddFlow, AddState } from './addFlow';

const TRY_AGAIN = ['try_again', 'preview_again', 'verify_email'];

/** Which limit of the plan stopped this. */
function limitText(account: Account | undefined, productId: string | null): string | null {
    const max = productId === null ? account?.limits.products_max : account?.limits.shops_per_product;

    return max === undefined || max === null ? null : t(productId === null ? 'add.limitProducts' : 'add.limitShops', { max });
}

function leadsOf(error: ApiError): { shop?: string; host: string }[] {
    return Array.isArray(error.details.leads) ? error.details.leads : [];
}

/** Why a page cannot be added, with what the server says can still be done. */
export function Refusal({ state, flow }: { state: Extract<AddState, { kind: 'error' }>; flow: AddFlow }) {
    const { error, productId } = state;
    const account = useAccount().data;
    const [waiting, setWaiting] = useState(error.retryAfter !== null && error.retryAfter > 0);

    useEffect(() => {
        if (error.retryAfter === null) {
            return;
        }

        const timer = setTimeout(() => setWaiting(false), error.retryAfter * 1000);

        return () => clearTimeout(timer);
    }, [error]);

    const leads = leadsOf(error);
    const canKeep = error.actions.includes('keep_as_link');
    const canRetry = error.status === 0 || error.status >= 500 || error.actions.some((action) => TRY_AGAIN.includes(action));

    return (
        <View style={{ gap: space.m }}>
            <Text>{(error.code === 'plan_limit' && limitText(account, productId)) || errorText(error)}</Text>
            {leads.length > 0 && (
                <View>
                    <Text>{t('add.leads')}</Text>
                    {leads.map(({ shop, host }) => (
                        <Text key={host} color="muted">
                            {shop === undefined ? host : `${shop} (${host})`}
                        </Text>
                    ))}
                </View>
            )}
            {canKeep && productId !== null && <Button label={t('add.keepAsLink')} onPress={() => void flow.keepAsLink(productId)} />}
            {canKeep && productId === null && (
                // A link without a price needs a product to belong to.
                <Button kind="secondary" label={t('add.toExisting')} onPress={() => flow.pickProduct()} />
            )}
            {error.actions.includes('open_in_dipcatch') && productId !== null && (
                <Button label={t('add.openProduct')} onPress={() => flow.finish(productId)} />
            )}
            {canRetry && <Button kind="secondary" label={t('action.tryAgain')} disabled={waiting} onPress={() => void state.again()} />}
        </View>
    );
}
