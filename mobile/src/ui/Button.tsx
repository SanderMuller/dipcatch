import { ActivityIndicator, Pressable, View } from 'react-native';
import { Text } from './Text';
import { radius, space, TOUCH, useColors } from './theme';

interface Props {
    label: string;
    /** What a screen reader says, when the label needs its surroundings. */
    spokenLabel?: string;
    onPress: () => void;
    kind?: 'primary' | 'secondary';
    busy?: boolean;
    disabled?: boolean;
}

export function Button({ label, spokenLabel, onPress, kind = 'primary', busy = false, disabled = false }: Props) {
    const colors = useColors();
    const isPrimary = kind === 'primary';

    return (
        <Pressable
            accessibilityRole="button"
            accessibilityLabel={spokenLabel}
            accessibilityState={{ busy, disabled: busy || disabled }}
            disabled={busy || disabled}
            onPress={onPress}
            style={({ pressed }) => ({
                minHeight: TOUCH,
                flexDirection: 'row',
                alignItems: 'center',
                justifyContent: 'center',
                paddingHorizontal: space.l,
                paddingVertical: space.s,
                borderRadius: radius.control,
                borderWidth: 1,
                borderColor: isPrimary ? colors.button : colors.line,
                backgroundColor: isPrimary ? colors.button : colors.paper,
                opacity: pressed || disabled ? 0.6 : 1,
            })}
        >
            {busy && (
                <View style={{ marginRight: space.s }}>
                    <ActivityIndicator size="small" color={isPrimary ? colors.onButton : colors.ink} />
                </View>
            )}
            <Text size="strong" color={isPrimary ? 'onButton' : 'ink'} style={{ textAlign: 'center', flexShrink: 1 }}>
                {label}
            </Text>
        </Pressable>
    );
}
