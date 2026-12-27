import { Pressable, View } from 'react-native';
import { Text } from './Text';
import { radius, space, TOUCH, useColors } from './theme';

interface Props<T extends string> {
    label: string;
    choices: readonly { value: T; label: string }[];
    chosen: T | null;
    onChoose: (value: T) => void;
}

/** One choice out of a few. */
export function Choices<T extends string>({ label, choices, chosen, onChoose }: Props<T>) {
    const colors = useColors();

    return (
        <View accessibilityRole="radiogroup" accessibilityLabel={label} style={{ flexDirection: 'row', flexWrap: 'wrap', gap: space.s }}>
            {choices.map((choice) => {
                const checked = choice.value === chosen;

                return (
                    <Pressable
                        key={choice.value}
                        accessibilityRole="radio"
                        accessibilityState={{ checked }}
                        onPress={() => onChoose(choice.value)}
                        style={{
                            minHeight: TOUCH,
                            minWidth: TOUCH,
                            maxWidth: '100%',
                            alignItems: 'center',
                            justifyContent: 'center',
                            paddingHorizontal: space.m,
                            paddingVertical: space.s,
                            borderRadius: radius.control,
                            borderWidth: 1,
                            borderColor: checked ? colors.ink : colors.line,
                            backgroundColor: checked ? colors.softYellow : colors.paper,
                        }}
                    >
                        <Text size="small" style={{ fontWeight: checked ? '600' : '400' }}>
                            {choice.label}
                        </Text>
                    </Pressable>
                );
            })}
        </View>
    );
}
