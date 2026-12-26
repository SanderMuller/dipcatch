import { useLocalSearchParams } from 'expo-router';
import { AddScreen } from '../../features/add/AddScreen';

export default function Add() {
    const { product, share } = useLocalSearchParams<{ product?: string; share?: string }>();

    // Every share starts over, also when this screen is open already.
    return <AddScreen key={share} productId={product ?? null} share={share ?? null} />;
}
