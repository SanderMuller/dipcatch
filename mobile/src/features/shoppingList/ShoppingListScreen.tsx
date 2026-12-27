import { router } from 'expo-router';
import { Alert, View } from 'react-native';
import type { ListItem } from '../../api/types';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';
import { ListRow } from './ListRow';
import { crossOff, removeFromList, takeBack, useShoppingList } from './useShoppingList';

export function ShoppingListScreen() {
    const { query, shown } = useShoppingList();
    const { groups, waiting, crossedOff } = shown;
    const isEmpty = groups.length === 0 && waiting.length === 0;

    return (
        <Screen title={t('tab.shoppingList')} refreshing={query.isRefetching} onRefresh={() => void query.refetch()}>
            <Answer query={query}>{() => isEmpty && <Empty />}</Answer>
            {waiting.length > 0 && (
                <Card>
                    <Text size="heading">{t('list.waiting')}</Text>
                    {waiting.map((product) => (
                        <ListRow
                            key={product.product_id}
                            product={product}
                            onCross={() => takeBack(product)}
                            onRemove={() => takeBack(product)}
                        />
                    ))}
                </Card>
            )}
            {groups.map(({ shop, items }) => (
                <Card key={shop?.host ?? ''}>
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: space.m }}>
                        <Text size="heading" style={{ flexShrink: 1 }}>
                            {shop?.name ?? t('list.notSold')}
                        </Text>
                        <Text color="muted">{t('list.toBuy', { count: items.filter((item) => !item.crossed_off).length })}</Text>
                    </View>
                    {items.map((item) => (
                        <ListRow
                            key={item.product_id}
                            product={item}
                            price={item.price_text}
                            note={item.price_note}
                            crossedOff={item.crossed_off}
                            onCross={() => crossOff(item, !item.crossed_off)}
                            onRemove={() => removeFromList([item])}
                        />
                    ))}
                </Card>
            ))}
            {crossedOff.length > 0 && (
                <Button
                    kind="secondary"
                    label={t('list.clear', { count: crossedOff.length })}
                    onPress={() => askToClear(crossedOff)}
                />
            )}
        </Screen>
    );
}

function askToClear(items: ListItem[]): void {
    Alert.alert(t('list.clear', { count: items.length }), t('list.clearQuestion'), [
        { text: t('action.cancel'), style: 'cancel' },
        { text: t('list.clearYes'), style: 'destructive', onPress: () => removeFromList(items) },
    ]);
}

function Empty() {
    return (
        <View style={{ gap: space.s, paddingVertical: space.l }}>
            <Text size="heading">{t('list.empty')}</Text>
            <Text color="muted">{t('list.emptyText')}</Text>
            <Button label={t('product.toProducts')} onPress={() => router.navigate('/')} />
        </View>
    );
}
