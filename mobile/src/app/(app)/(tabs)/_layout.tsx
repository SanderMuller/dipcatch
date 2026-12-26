import { NativeTabs } from 'expo-router/native-tabs';
import { t } from '../../../i18n';
import { useColors } from '../../../ui/theme';

export default function TabsLayout() {
    const colors = useColors();

    return (
        <NativeTabs
            backgroundColor={colors.paper}
            indicatorColor={colors.softYellow}
            rippleColor={colors.softYellow}
            iconColor={{ default: colors.muted, selected: colors.ink }}
            labelStyle={{ default: { color: colors.muted }, selected: { color: colors.ink } }}
            labelVisibilityMode="labeled"
        >
            <NativeTabs.Trigger name="index">
                <NativeTabs.Trigger.Icon src={require('../../../../assets/icons/products.png')} renderingMode="template" />
                <NativeTabs.Trigger.Label>{t('tab.products')}</NativeTabs.Trigger.Label>
            </NativeTabs.Trigger>
            <NativeTabs.Trigger name="shopping-list">
                <NativeTabs.Trigger.Icon src={require('../../../../assets/icons/shopping-list.png')} renderingMode="template" />
                <NativeTabs.Trigger.Label>{t('tab.shoppingList')}</NativeTabs.Trigger.Label>
            </NativeTabs.Trigger>
            <NativeTabs.Trigger name="alerts">
                <NativeTabs.Trigger.Icon src={require('../../../../assets/icons/alerts.png')} renderingMode="template" />
                <NativeTabs.Trigger.Label>{t('tab.alerts')}</NativeTabs.Trigger.Label>
            </NativeTabs.Trigger>
            <NativeTabs.Trigger name="account">
                <NativeTabs.Trigger.Icon src={require('../../../../assets/icons/account.png')} renderingMode="template" />
                <NativeTabs.Trigger.Label>{t('tab.account')}</NativeTabs.Trigger.Label>
            </NativeTabs.Trigger>
        </NativeTabs>
    );
}
