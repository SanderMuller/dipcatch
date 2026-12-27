import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import type { ApiError } from '../../api/errors';
import { errorText } from '../../api/errors';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';
import { useAccount } from '../account/useAccount';
import { canGetPro } from '../billing/PlanStatus';
import type { AddFlow, AddState } from './addFlow';

const TRY_AGAIN = ['try_again', 'preview_again', 'verify_email'];

function leadsOf(error: ApiError): { shop?: string; host: string }[] {
    return Array.isArray(error.details.leads) ? error.details.leads : [];
}

/** Why a page cannot be added, with what the server says can still be done. */
export function Refusal({ state, flow }: { state: Extract<AddState, { kind: 'error' }>; flow: AddFlow }) {
    const { error, productId } = state;
    const account = useAccount().data;
    // Null means no limit, undefined that the account is not loaded.
    const max = productId === null ? account?.limits.products_max : account?.limits.shops_per_product;
    const [maxThen] = useState(max);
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
    const isLimit = error.code === 'plan_limit';
    const limitRaised = isLimit && typeof maxThen === 'number' && (max === null || (max !== undefined && max > maxThen));
    const canRetry = limitRaised || error.status === 0 || error.status >= 500 || error.actions.some((action) => TRY_AGAIN.includes(action));

    function refusalText(): string {
        if (limitRaised) {
            return t('add.limitRaised');
        }

        return isLimit && typeof max === 'number' ? t(productId === null ? 'add.limitProducts' : 'add.limitShops', { max }) : errorText(error);
    }

    return (
        <View style={{ gap: space.m }}>
            <Text>{refusalText()}</Text>
            {isLimit && !limitRaised && account !== undefined && canGetPro(account.billing) && (
                <Button label={t('pro.see')} onPress={() => router.push('/pro')} />
            )}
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
