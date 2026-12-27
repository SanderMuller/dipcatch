import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Choices } from '../../ui/Choices';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { TextField } from '../../ui/TextField';
import { space, useColors } from '../../ui/theme';
import { PriceTag } from './PriceTag';
import { listProducts, type Sort } from './productList';
import { ProductRow } from './ProductRow';
import { useProducts } from './useProducts';

const add = (): void => router.push('/add');

export function ProductsScreen() {
    const colors = useColors();
    const insets = useSafeAreaInsets();
    const products = useProducts();
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<Sort>('drop');
    const shown = useMemo(() => listProducts(products.data ?? [], search, sort), [products.data, search, sort]);
    const isEmpty = products.data?.length === 0;

    const header = (
        <View style={{ gap: space.m }}>
            <Text size="title">{t('tab.products')}</Text>
            <Answer query={products}>
                {() =>
                    isEmpty ? (
                        <View style={{ gap: space.s, paddingVertical: space.l }}>
                            <Text size="heading">{t('products.empty')}</Text>
                            <Text color="muted">{t('products.emptyText')}</Text>
                        </View>
                    ) : null
                }
            </Answer>
            <Button label={t('products.add')} onPress={add} />
            {!isEmpty && products.data !== undefined && (
                <>
                    <TextField
                        label={t('products.search')}
                        hideLabel
                        value={search}
                        onChangeText={setSearch}
                        inputMode="search"
                        returnKeyType="search"
                        autoCorrect={false}
                    />
                    <Choices
                        label={t('products.sort')}
                        chosen={sort}
                        onChoose={setSort}
                        choices={[
                            { value: 'drop', label: t('products.sortDrop') },
                            { value: 'newest', label: t('products.sortNewest') },
                            { value: 'name', label: t('products.sortName') },
                        ]}
                    />
                    {shown.length === 0 && (
                        <Text color="muted" accessibilityLiveRegion="polite">
                            {t('products.noMatch', { search: search.trim() })}
                        </Text>
                    )}
                </>
            )}
        </View>
    );

    return (
        <FlatList
            data={shown}
            keyExtractor={(product) => product.id}
            renderItem={({ item }) => (
                <ProductRow title={item.title} imageUrl={item.image_url} onPress={() => router.push(`/product/${item.id}`)}>
                    <PriceTag product={item} />
                </ProductRow>
            )}
            ListHeaderComponent={header}
            keyboardShouldPersistTaps="handled"
            keyboardDismissMode="on-drag"
            style={{ flex: 1, backgroundColor: colors.canvas }}
            contentContainerStyle={{
                gap: space.m,
                paddingTop: insets.top + space.m,
                paddingBottom: insets.bottom + space.l,
                paddingLeft: insets.left + space.m,
                paddingRight: insets.right + space.m,
            }}
            refreshControl={
                <RefreshControl
                    refreshing={products.isRefetching}
                    onRefresh={() => void products.refetch()}
                    progressViewOffset={insets.top}
                    colors={[colors.brand]}
                    progressBackgroundColor={colors.paper}
                />
            }
        />
    );
}
