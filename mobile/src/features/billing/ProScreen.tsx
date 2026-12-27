import { useMutation, useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';
import { api } from '../../api/client';
import { errorText } from '../../api/errors';
import type { Account, Billing } from '../../api/types';
import { sessionNumber } from '../../auth/session';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Notice } from '../../ui/Notice';
import { Screen } from '../../ui/Screen';
import { Answer, Loading } from '../../ui/states';
import { Text } from '../../ui/Text';
import { keepBilling, useAccount } from '../account/useAccount';
import { refreshProducts } from '../products/useProducts';
import { canGetPro, PlanStatus } from './PlanStatus';
import { plansFor } from './play';
import { buy, sendOwnedAgain, useBuying } from './purchases';

export function ProScreen() {
    const account = useAccount();

    useEffect(sendOwnedAgain, []);

    return (
        <Screen underAppBar refreshing={account.isRefetching} onRefresh={() => void account.refetch()}>
            <Answer query={account} stale="stale.details">
                {(data) => (
                    <>
                        <Card>
                            <PlanStatus account={data} />
                        </Card>
                        {data.billing.status.kind !== 'blocked' && <Benefits billing={data.billing} />}
                        <Offer account={data} />
                    </>
                )}
            </Answer>
        </Screen>
    );
}

function Benefits({ billing: { pro } }: { billing: Billing }) {
    return (
        <Card>
            <Text size="heading">{t('pro.adds')}</Text>
            <Text>{pro.products_max === null ? t('pro.productsAny') : t('pro.products', { max: pro.products_max })}</Text>
            <Text>{t('pro.shops')}</Text>
            <Text>{t('pro.checks', { hours: pro.check_hours })}</Text>
            <Text>{t('pro.history', { days: pro.history_days })}</Text>
            <Text color="muted">{t('pro.everywhere')}</Text>
        </Card>
    );
}

function Offer({ account: { billing } }: { account: Account }) {
    const isBuying = useBuying();
    const trial = useMutation({
        mutationFn: async () => {
            const session = sessionNumber();
            await keepBilling(await api.startTrial(), session);
        },
        // It can have started while the answer got lost.
        onError: refreshProducts,
    });

    return (
        <>
            {billing.trial_days !== null && (
                <Card>
                    <Button
                        label={t('pro.tryFree', { days: billing.trial_days })}
                        busy={trial.isPending}
                        disabled={isBuying}
                        onPress={() => trial.mutate()}
                    />
                    <Text size="small" color="muted">
                        {t('pro.tryText')}
                    </Text>
                    {trial.isError && <Notice text={errorText(trial.error)} />}
                </Card>
            )}
            {billing.can_buy && <Plans billing={billing} isBuying={isBuying} isWaiting={trial.isPending} />}
            {billing.status.kind === 'free' && !canGetPro(billing) && <Text color="muted">{t('pro.closed')}</Text>}
        </>
    );
}

function Plans({ billing, isBuying, isWaiting }: { billing: Billing; isBuying: boolean; isWaiting: boolean }) {
    const plans = useQuery({
        queryKey: ['play-plans', billing.product],
        queryFn: () => plansFor(billing),
        staleTime: 5 * 60_000,
    });

    if (plans.isPending) {
        return <Loading label={t('pro.loading')} />;
    }

    if (plans.data === undefined || plans.data.length === 0) {
        return (
            <Notice text={t('pro.noPlay')}>
                <Button kind="secondary" label={t('action.tryAgain')} busy={plans.isFetching} onPress={() => void plans.refetch()} />
            </Notice>
        );
    }

    return (
        <Card>
            {plans.data.map((plan) => (
                <Button
                    key={plan.period}
                    kind={billing.trial_days === null && plan.period === 'monthly' ? 'primary' : 'secondary'}
                    label={t(plan.period === 'monthly' ? 'pro.monthly' : 'pro.yearly', { price: plan.price })}
                    disabled={isBuying || isWaiting}
                    onPress={() => void buy(plan)}
                />
            ))}
            {isBuying && <Notice text={t('pro.confirming')} />}
            <Text size="small" color="muted">
                {t('pro.terms')}
            </Text>
        </Card>
    );
}
