import { useState } from 'react';
import { View } from 'react-native';
import type { FoundProduct, Page, PagePreview, PackAmount, SearchAnswer, ShopPreview, Variant } from '../../api/types';
import { t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { ProductImage } from '../../ui/ProductImage';
import { Answer, Loading } from '../../ui/states';
import { Text } from '../../ui/Text';
import { TextField } from '../../ui/TextField';
import { space } from '../../ui/theme';
import { listProducts } from '../products/productList';
import { ProductRow } from '../products/ProductRow';
import { useProducts } from '../products/useProducts';
import type { AddFlow, AddState } from './addFlow';
import { Refusal } from './Refusal';

/** What the Add screen shows below its field. */
export function Step({ state, flow }: { state: AddState; flow: AddFlow }) {
    switch (state.kind) {
        case 'start':
        case 'saved':
            return null;
        case 'working':
            return <Working state={state} flow={flow} />;
        case 'results':
            return <Results answer={state.answer} flow={flow} />;
        case 'preview':
            return (
                <>
                    <Preview preview={state.preview} flow={flow} />
                    <BackToResults flow={flow} />
                </>
            );
        case 'variant':
            return <Variants variants={state.variants} productId={state.productId} flow={flow} />;
        case 'pick':
            return <Pick flow={flow} />;
        case 'notes':
            return <Notes shop={state.shop} priceChanged={state.priceChanged} flow={flow} />;
        case 'error':
            return (
                <>
                    <Refusal key={state.error.code} state={state} flow={flow} />
                    <BackToResults flow={flow} />
                </>
            );
    }
}

function BackToResults({ flow }: { flow: AddFlow }) {
    return flow.results === null ? null : (
        <Button kind="secondary" label={t('add.backToResults')} onPress={() => flow.backToResults()} />
    );
}

const WORKING = { searching: 'add.searching', reading: 'add.reading', saving: 'add.saving' } as const;

function Working({ state, flow }: { state: Extract<AddState, { kind: 'working' }>; flow: AddFlow }) {
    const label = state.host === null ? t(WORKING[state.on]) : t('add.readingAt', { shop: state.host });

    return (
        <View style={{ gap: space.s }}>
            <Loading label={label} />
            <Text color="muted" style={{ textAlign: 'center' }}>
                {label}
            </Text>
            {state.on !== 'saving' && <Button kind="secondary" label={t('action.cancel')} onPress={() => flow.cancel()} />}
        </View>
    );
}

function Results({ answer, flow }: { answer: SearchAnswer; flow: AddFlow }) {
    return (
        <>
            {answer.results.length === 0 && <Text color="muted">{t('add.noResults')}</Text>}
            {answer.incomplete && (
                <Text size="small" color="muted">
                    {t('add.incomplete')}
                </Text>
            )}
            {answer.results.map((result) => (
                <ProductRow key={result.url} title={result.title} imageUrl={result.image_url} onPress={() => void flow.open(result.url)}>
                    <Text size="small" color="muted">
                        {[result.shop, result.pack_text, result.price_text].filter((fact) => fact !== null).join(' · ')}
                    </Text>
                </ProductRow>
            ))}
        </>
    );
}

function PageCard({ page }: { page: Page }) {
    return (
        <Card>
            <View style={{ flexDirection: 'row', gap: space.m }}>
                <ProductImage url={page.image_url} size={72} />
                <View style={{ flex: 1, gap: space.xs }}>
                    {page.title !== null && <Text>{page.title}</Text>}
                    <Text size="strong">{page.price_text ?? t('product.noPrice')}</Text>
                    {page.shop !== null && (
                        <Text size="small" color="muted">
                            {page.shop}
                        </Text>
                    )}
                </View>
            </View>
        </Card>
    );
}

/** One of the user's own products, to add the page to or to open. */
function Own({ product, onPress }: { product: FoundProduct; onPress: () => void }) {
    const shops = product.shop_count === 1 ? t('product.shopOne') : t('product.shopMany', { count: product.shop_count });

    return (
        <ProductRow title={product.title} imageUrl={product.image_url} onPress={onPress}>
            <Text size="small" color="muted">
                {[product.price_text, shops].filter((fact) => fact !== null).join(' · ')}
            </Text>
        </ProductRow>
    );
}

function Preview({ preview, flow }: { preview: PagePreview; flow: AddFlow }) {
    const { page, draft, match } = preview;
    const [title, setTitle] = useState(flow.title ?? page?.title ?? '');

    if (match.kind === 'tracked') {
        return (
            <>
                <Text size="heading">{t('add.tracked')}</Text>
                {match.products.map((product) => (
                    <View key={product.id} style={{ gap: space.s }}>
                        <Own product={product} onPress={() => flow.finish(product.id)} />
                        <Button label={t('add.openProduct')} onPress={() => flow.finish(product.id)} />
                    </View>
                ))}
            </>
        );
    }

    const name = title.trim();
    const strong = match.kind === 'strong' ? match.products[0] : undefined;
    const track = (): void => {
        if (draft !== null) {
            void flow.trackAsNew(draft, name === '' || name === page?.title ? null : name);
        }
    };

    return (
        <>
            {page !== null && <PageCard page={page} />}
            {strong !== undefined && (
                <>
                    <Text size="heading">{t('add.strong')}</Text>
                    <Own product={strong} onPress={() => void flow.choose(strong.id)} />
                    <Button label={t('add.addShop')} onPress={() => void flow.addTo(strong.id)} />
                </>
            )}
            {match.kind === 'choose' && (
                <>
                    <Text size="heading">{t('add.choose')}</Text>
                    {match.products.map((product) => (
                        <Own key={product.id} product={product} onPress={() => void flow.choose(product.id)} />
                    ))}
                </>
            )}
            {match.kind === 'none' && <TextField label={t('product.name')} value={title} onChangeText={setTitle} maxLength={255} />}
            {draft !== null && (
                <Button
                    kind={match.kind === 'none' ? 'primary' : 'secondary'}
                    label={t(match.kind === 'none' ? 'add.track' : 'add.trackAsNew')}
                    onPress={track}
                />
            )}
            <Button kind="secondary" label={t('add.toExisting')} onPress={() => flow.pickProduct()} />
        </>
    );
}

function Variants({ variants, productId, flow }: { variants: Variant[]; productId: string | null; flow: AddFlow }) {
    return (
        <>
            <Text size="heading">{t('add.variant')}</Text>
            {variants.map((variant) => (
                <Button
                    key={variant.key}
                    kind="secondary"
                    label={[variant.title ?? variant.key, variant.price_text].filter((fact) => fact !== null).join(' · ')}
                    onPress={() => void flow.chooseVariant(variant.key, productId)}
                />
            ))}
        </>
    );
}

function Pick({ flow }: { flow: AddFlow }) {
    const products = useProducts();
    const [search, setSearch] = useState('');

    return (
        <>
            <Text size="heading">{t('add.pick')}</Text>
            <TextField label={t('products.search')} hideLabel value={search} onChangeText={setSearch} autoCorrect={false} />
            <Answer query={products}>
                {(all) =>
                    listProducts(all, search, 'name').map((product) => (
                        <Own key={product.id} product={product} onPress={() => void flow.choose(product.id)} />
                    ))
                }
            </Answer>
            <Button kind="secondary" label={t('action.cancel')} onPress={() => flow.cancel()} />
        </>
    );
}

function size(amount: PackAmount | null): string {
    if (amount === null) {
        return '?';
    }

    const quantity = Number.isInteger(amount.quantity) ? String(amount.quantity) : amount.quantity.toFixed(1);

    return amount.unit === 'piece' ? `${quantity} ×` : `${quantity} ${amount.unit}`;
}

function Notes({ shop, priceChanged, flow }: { shop: ShopPreview; priceChanged: boolean; flow: AddFlow }) {
    const { notes, page, product } = shop;
    const lines = [
        priceChanged && t('add.notePrice', { price: page.price_text ?? '?' }),
        notes.pack_size !== null && t('add.notePack', { page: size(notes.pack_size.page), product: size(notes.pack_size.product) }),
        notes.variant_picked && t('add.noteVariant'),
        notes.doubts_same_product && t('add.noteDoubts'),
        notes.tracked_elsewhere.length > 0 && t('add.noteElsewhere', { titles: notes.tracked_elsewhere.join(', ') }),
    ].filter((line) => line !== false);

    return (
        <>
            <PageCard page={page} />
            {lines.length > 0 && (
                <Card>
                    <Text size="heading">{t('add.notes')}</Text>
                    {lines.map((line) => (
                        <Text key={line}>{line}</Text>
                    ))}
                </Card>
            )}
            <Text color="muted">{t('add.goesTo', { product: product.title })}</Text>
            <Button label={t(lines.length > 0 ? 'add.anyway' : 'add.addShop')} onPress={() => void flow.confirm(product.id, shop.draft)} />
            <BackToResults flow={flow} />
        </>
    );
}
