import { router } from 'expo-router';
import { View } from 'react-native';
import type { ProductDetail } from '../../api/types';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Text } from '../../ui/Text';

export function AlertCard({ product }: { product: ProductDetail }) {
    const { rules } = product.alert;

    return (
        <Card>
            <Text size="heading">{t('alert.title')}</Text>
            {rules.length === 0 && <Text color="muted">{t('alert.none')}</Text>}
            {rules.map((rule, index) => {
                const text = rule.is_target ? t('alert.target', { price: rule.text }) : rule.text;

                return (
                    <View key={rule.text}>
                        <Text size={index === 0 ? 'strong' : 'body'}>{index === 0 ? text : t('alert.or', { rule: text })}</Text>
                        {rule.note !== null && (
                            <Text size="small" color="muted">
                                {rule.note}
                            </Text>
                        )}
                    </View>
                );
            })}
            <Button
                kind="secondary"
                label={t(product.has_target ? 'alert.change' : 'alert.set')}
                onPress={() => router.push(`/product/${product.id}/alert`)}
            />
        </Card>
    );
}
