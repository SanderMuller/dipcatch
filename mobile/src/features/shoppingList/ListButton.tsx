import type { ProductDetail } from '../../api/types';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { addToList, removeFromList, takeBack, useShoppingList } from './useShoppingList';

export function ListButton({ product }: { product: ProductDetail }) {
    const { query, shown } = useShoppingList();
    const item = shown.groups.flatMap((group) => group.items).find((listed) => listed.product_id === product.id);
    const added = shown.waiting.find((waiting) => waiting.product_id === product.id);

    if (item !== undefined) {
        return <Button kind="secondary" label={t('list.remove')} onPress={() => removeFromList([item])} />;
    }

    if (added !== undefined) {
        return <Button kind="secondary" label={t('list.remove')} onPress={() => takeBack(added)} />;
    }

    if (query.data === undefined && product.on_shopping_list) {
        // Which entry to remove is not known before the list is here.
        return null;
    }

    return (
        <Button
            kind="secondary"
            label={t('list.add')}
            onPress={() => addToList({ product_id: product.id, title: product.title, image_url: product.image_url })}
        />
    );
}
