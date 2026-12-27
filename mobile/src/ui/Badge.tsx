import { View } from 'react-native';
import { Text } from './Text';
import { space, useColors } from './theme';

export function Badge({ text, good = false }: { text: string; good?: boolean }) {
    const colors = useColors();

    return (
        <View
            style={{
                paddingHorizontal: space.s,
                paddingVertical: 2,
                maxWidth: '100%',
                borderRadius: 999,
                borderWidth: 1,
                borderColor: good ? colors.savings : colors.line,
            }}
        >
            <Text size="small" color={good ? 'savings' : 'muted'}>
                {text}
            </Text>
        </View>
    );
}
