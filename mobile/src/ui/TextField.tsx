import { TextInput, View, type TextInputProps } from 'react-native';
import { Text } from './Text';
import { radius, space, TOUCH, useColors } from './theme';

interface Props extends Omit<TextInputProps, 'style'> {
    label: string;
    /** For a field whose place says enough, such as a search field. The label is then the hint in it. */
    hideLabel?: boolean;
}

export function TextField({ label, hideLabel = false, ...props }: Props) {
    const colors = useColors();

    return (
        <View style={{ gap: space.xs }}>
            {!hideLabel && <Text size="small">{label}</Text>}
            <TextInput
                accessibilityLabel={label}
                placeholder={hideLabel ? label : undefined}
                placeholderTextColor={colors.muted}
                cursorColor={colors.brand}
                {...props}
                style={{
                    minHeight: TOUCH,
                    paddingHorizontal: space.m,
                    paddingVertical: space.s,
                    borderRadius: radius.control,
                    borderWidth: 1,
                    borderColor: colors.muted,
                    backgroundColor: colors.paper,
                    color: colors.ink,
                    fontFamily: 'Geist',
                    fontSize: 16,
                }}
            />
        </View>
    );
}
