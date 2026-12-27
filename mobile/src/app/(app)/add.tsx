import { useLocalSearchParams } from 'expo-router';
import { AddScreen } from '../../features/add/AddScreen';

const PRODUCT_ID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;

export default function Add() {
    const { product, share } = useLocalSearchParams<{ product?: string; share?: string }>();

    // Every share starts over, also when this screen is open already.
    return <AddScreen key={share} productId={product !== undefined && PRODUCT_ID.test(product) ? product : null} share={share ?? null} />;
}
