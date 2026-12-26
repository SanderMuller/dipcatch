import { useLocalSearchParams } from 'expo-router';
import { ProductScreen } from '../../../../features/product/ProductScreen';

export default function Product() {
    const { id } = useLocalSearchParams<{ id: string }>();

    return <ProductScreen key={id} id={id} />;
}
