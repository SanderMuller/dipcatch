import { View } from 'react-native';
import type { Account, Billing } from '../../api/types';
import { config } from '../../config';
import { formatDay, t } from '../../i18n';
import { openLink } from '../../links/openLink';
import { Button } from '../../ui/Button';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';

export function canGetPro(billing: Billing): boolean {
    return billing.can_buy || billing.trial_days !== null;
}

export function PlanStatus({ account }: { account: Account }) {
    const { status, manage_in_play: atGoogle, product } = account.billing;
    const toFix = status.kind === 'play_grace' || status.kind === 'play_on_hold';

    return (
        <View accessibilityLiveRegion="polite" style={{ gap: space.m }}>
            <Text>{statusText(account)}</Text>
            {atGoogle && (
                <Button kind="secondary" label={t(toFix ? 'pro.fix' : 'pro.manage')} onPress={() => void openLink(manageUrl(product), t('pro.noPlay'))} />
            )}
        </View>
    );
}

function statusText({ billing: { status }, limits }: Account): string {
    const date = status.date === null ? null : formatDay(new Date(status.date));

    switch (status.kind) {
        case 'free':
            return t('pro.free', { products: limits.products_max ?? '∞', shops: limits.shops_per_product ?? '∞' });
        case 'account_trial':
            return t('pro.trial', { date: date ?? '' });
        case 'play':
            return date === null ? t('pro.play') : `${t('pro.play')} ${t(status.renews ? 'pro.renews' : 'pro.ends', { date })}`;
        case 'play_grace':
            return t('pro.grace');
        case 'play_paused':
            return t('pro.paused');
        case 'play_on_hold':
            return t('pro.onHold');
        case 'website':
            return t('pro.website');
        case 'comped':
            return t('pro.comped');
        case 'blocked':
            return t('pro.blocked');
    }
}

function manageUrl(product: string | null): string {
    const page = 'https://play.google.com/store/account/subscriptions';

    return product === null ? page : `${page}?sku=${encodeURIComponent(product)}&package=${config.packageName}`;
}
