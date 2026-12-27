import { useState } from 'react';
import { View } from 'react-native';
import { errorText } from '../../api/errors';
import { t } from '../../i18n';
import { Card } from '../../ui/Card';
import { Choices } from '../../ui/Choices';
import { Failed, Loading } from '../../ui/states';
import { Text } from '../../ui/Text';
import { useAccount } from '../account/useAccount';
import { isPerUnit } from './chart';
import { PriceChart } from './PriceChart';
import { useHistory } from './useProduct';

/** The website's own first choice: `ProductController::history()`. */
const FIRST_RANGE = '90';

export function HistoryCard({ id }: { id: string }) {
    const [range, setRange] = useState(FIRST_RANGE);
    const history = useHistory(id, range);
    const ranges = (useAccount().data?.history_ranges ?? []).filter((choice) => choice.available);
    const perUnit = history.data !== undefined && isPerUnit(history.data) ? history.data.unit_label : null;

    return (
        <Card>
            <Text size="heading">{perUnit === null ? t('chart.title') : t('chart.titleUnit', { unit: perUnit })}</Text>
            {ranges.length > 1 && (
                <Choices
                    label={t('chart.range')}
                    chosen={range}
                    onChoose={setRange}
                    choices={ranges.map(({ key, label }) => ({ value: key, label }))}
                />
            )}
            {history.data !== undefined && !history.isError && (
                <View style={{ opacity: history.isPlaceholderData ? 0.5 : 1 }}>
                    <PriceChart history={history.data} />
                </View>
            )}
            {history.isPending && <Loading />}
            {history.isError && <Failed text={errorText(history.error)} onRetry={() => void history.refetch()} />}
        </Card>
    );
}
