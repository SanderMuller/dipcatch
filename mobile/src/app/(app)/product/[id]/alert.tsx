import { useLocalSearchParams } from 'expo-router';
import { AlertScreen } from '../../../../features/product/AlertScreen';

export default function ProductAlert() {
    const { id } = useLocalSearchParams<{ id: string }>();

    return <AlertScreen key={id} id={id} />;
}
