import { useMemo, useState } from 'react';
import { View, type GestureResponderEvent } from 'react-native';
import Svg, { Circle, Line, Path } from 'react-native-svg';
import type { History } from '../../api/types';
import { formatDay, t } from '../../i18n';
import { Text } from '../../ui/Text';
import { space, useColors } from '../../ui/theme';
import { nearest, plot, pricePoints, summary, type PricePoint } from './chart';

const HEIGHT = 180;

/** Room for a dot at the edge. */
const PADDING = 10;

function describe({ at, text, shop }: PricePoint): string {
    const price = text ?? t('chart.noPrice');

    return `${formatDay(at)}: ${shop === null ? price : `${price}, ${shop}`}`;
}

export function PriceChart({ history }: { history: History }) {
    const colors = useColors();
    const [width, setWidth] = useState(0);
    const [touched, setTouched] = useState<PricePoint | null>(null);
    const points = useMemo(() => pricePoints(history), [history]);
    const drawn = useMemo(() => plot(points, { width, height: HEIGHT, padding: PADDING }), [points, width]);
    const facts = summary(points);

    if (facts === null) {
        return <Text color="muted">{t('chart.empty')}</Text>;
    }

    const line = {
        low: t('chart.low', { price: facts.low.text ?? '' }),
        high: t('chart.high', { price: facts.high.text ?? '' }),
        last: t('chart.now', { price: facts.last.text ?? '' }),
    };
    const chosen = drawn.moments.find((moment) => moment.point === touched);
    const touch = (event: GestureResponderEvent): void =>
        setTouched(nearest(drawn.moments, event.nativeEvent.locationX)?.point ?? null);

    return (
        <View style={{ gap: space.s }}>
            <Text size="small" color={chosen === undefined ? 'muted' : 'ink'}>
                {chosen === undefined ? t('chart.hint') : describe(chosen.point)}
            </Text>
            <Text size="small">{line.high}</Text>
            <View
                testID="price-chart"
                accessible
                accessibilityRole="image"
                accessibilityLabel={`${line.low} (${formatDay(facts.low.at)}). ${line.high} (${formatDay(facts.high.at)}). ${line.last}.`}
                onLayout={(event) => setWidth(event.nativeEvent.layout.width)}
                onStartShouldSetResponder={() => true}
                onResponderGrant={touch}
                onResponderMove={touch}
                style={{ height: HEIGHT }}
            >
                {width > 0 && (
                    <View pointerEvents="none">
                        <Svg width={width} height={HEIGHT}>
                            {drawn.lines.map(({ path, area }) => (
                                <Path key={`area ${path}`} d={area} fill={colors.chartLine} fillOpacity={0.15} />
                            ))}
                            <Line x1={0} x2={width} y1={HEIGHT - 1} y2={HEIGHT - 1} stroke={colors.line} />
                            {chosen !== undefined && (
                                <Line x1={chosen.x} x2={chosen.x} y1={0} y2={HEIGHT} stroke={colors.muted} strokeDasharray="4 4" />
                            )}
                            {drawn.lines.map(({ path }) => (
                                <Path key={path} d={path} stroke={colors.chartLine} strokeWidth={2} strokeLinejoin="round" fill="none" />
                            ))}
                            {drawn.dots.map(({ x, y }, index) => (
                                <Circle key={index} cx={x} cy={y} r={4} fill={colors.chartLine} />
                            ))}
                            {drawn.alerts.map(({ x, y }, index) => (
                                <Circle key={index} cx={x} cy={y} r={5} fill={colors.alert} stroke={colors.paper} strokeWidth={2} />
                            ))}
                            {chosen !== undefined && chosen.y !== null && (
                                <Circle cx={chosen.x} cy={chosen.y} r={6} fill={colors.ink} stroke={colors.paper} strokeWidth={2} />
                            )}
                        </Svg>
                    </View>
                )}
            </View>
            <Text size="small">{line.low}</Text>
            <Dates points={points} />
            {drawn.alerts.length > 0 && (
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.s }}>
                    <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: colors.alert }} />
                    <Text size="small">{t('chart.alerted')}</Text>
                </View>
            )}
        </View>
    );
}

function Dates({ points }: { points: PricePoint[] }) {
    const first = points[0];
    const last = points.at(-1);

    if (first === undefined || last === undefined) {
        return null;
    }

    const days = [...new Set([formatDay(first.at), formatDay(last.at)])];

    return (
        <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            {days.map((day) => (
                <Text key={day} size="small" color="muted">
                    {day}
                </Text>
            ))}
        </View>
    );
}
