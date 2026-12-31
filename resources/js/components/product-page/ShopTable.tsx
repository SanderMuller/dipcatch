import { ArrowTopRightOnSquareIcon, BuildingStorefrontIcon, ExclamationTriangleIcon, PencilSquareIcon, TrashIcon } from '@heroicons/react/20/solid';
import { CheckCircleIcon, EllipsisHorizontalIcon, PencilSquareIcon as NoteIcon, QuestionMarkCircleIcon, XCircleIcon } from '@heroicons/react/16/solid';
import type { HTMLAttributes, ReactElement, TdHTMLAttributes } from 'react';
import { PackLine, PriceVerdict, ShopFreshness, ShopPrice, UnitPrice } from '@/components/shop/Price';
import { ShopDeal } from '@/components/shop/ShopDeal';
import { ShopLink } from '@/components/shop/ShopName';
import type { IconType } from '@/components/ui/Button';
import { buttonClass } from '@/components/ui/Button';
import { Menu, MenuButton, MenuItem, MenuSeparator } from '@/components/ui/Menu';
import { Text } from '@/components/ui/Text';
import { Tooltip } from '@/components/ui/Tooltip';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import type { ShopComparison, ShopRow } from '@/types/product-page';
import type { Stock } from '@/types/generated';

const small = 'text-base text-zinc-500 sm:text-sm dark:text-zinc-400';

const hintClass = 'cursor-help rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

type Actions = {
    onEdit: (shop: ShopRow) => void;
    /** Opens the same panel, at "How much is in this pack?". */
    onAskSize: (shop: ShopRow) => void;
    onRemove: (shop: ShopRow) => void;
};

/** The button of a row's menu, to give focus back to after its panel closes. */
export function shopActionsId(shop: { id: string }): string {
    return `shop-actions-${shop.id}`;
}

export function ShopTable({ shops, ...actions }: { shops: ShopComparison } & Actions): ReactElement {
    return (
        <div className="mt-4 overflow-x-auto">
            <table className="w-full min-w-full border-separate border-spacing-0 text-zinc-800 dark:text-white">
                <thead>
                    <tr>
                        <HeaderCell>Shop</HeaderCell>
                        <HeaderCell className="hidden @2xl:table-cell">Pack size</HeaderCell>
                        <HeaderCell>{shops.priceLabel}</HeaderCell>
                        <HeaderCell className="hidden @4xl:table-cell">In stock</HeaderCell>
                        <HeaderCell className="hidden @4xl:table-cell">Price read</HeaderCell>
                        {/* Named for screen readers only on a narrow table: the word is wider than the menu button under it. */}
                        <HeaderCell align="text-end"><span className="sr-only @2xl:not-sr-only">Actions</span></HeaderCell>
                    </tr>
                </thead>
                <tbody>
                    {shops.rows.map((shop) => <Row key={shop.id} shop={shop} unitPriceHint={shops.unitPriceHint} {...actions} />)}
                    {shops.rows.length === 0 && (
                        <tr>
                            <td colSpan={6} className="py-10 text-center"><Text className="text-zinc-500">No shops yet. Add one to start following a price.</Text></td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}

function HeaderCell({ className, align = 'text-start', ...attributes }: HTMLAttributes<HTMLTableCellElement> & { align?: 'text-start' | 'text-end' }): ReactElement {
    return <th scope="col" {...attributes} className={cn('border-b border-zinc-800/10 px-3 py-3 text-sm font-medium text-zinc-800 first:ps-0 last:pe-0 dark:border-white/20 dark:text-white', align, className)} />;
}

function Cell({ className, ...attributes }: TdHTMLAttributes<HTMLTableCellElement>): ReactElement {
    return <td {...attributes} className={cn('border-b border-zinc-800/10 px-3 py-3 align-top text-sm text-zinc-500 group-last/row:border-b-0 first:ps-0 last:pe-0 dark:border-white/20 dark:text-zinc-300', className)} />;
}

function Row({ shop, unitPriceHint, onEdit, onAskSize, onRemove }: { shop: ShopRow; unitPriceHint: string | null } & Actions): ReactElement {
    return (
        <tr className="group/row" data-test="shop-row">
            <Cell className="max-w-56">
                <ShopLink shop={shop.shop} />
                {shop.notes !== null && shop.notes !== '' && (
                    <Tooltip content={shop.notes}>
                        <span tabIndex={0} role="img" aria-label="Your notes" className={cn('ms-1 inline-block align-middle', hintClass)} data-slot="notes_indicator">
                            <NoteIcon className="size-3 text-zinc-400" aria-hidden="true" />
                        </span>
                    </Tooltip>
                )}
            </Cell>
            {/* The size the comparison uses: the shop's own, or the one it borrowed, which the unit price beside it marks as estimated. */}
            <Cell className="hidden tabular-nums @2xl:table-cell" data-test="shop-pack-size">
                {shop.packSize ?? (
                    <>
                        <span aria-hidden="true" className="text-zinc-400">–</span>
                        <span className="sr-only">Unknown</span>
                    </>
                )}
            </Cell>
            <Cell className="tabular-nums" data-test="shop-price-cell">
                {shop.pack === null
                    ? <PackPrice shop={shop} onAskSize={onAskSize} />
                    : <PricePerUnit shop={shop} pack={shop.pack} hint={unitPriceHint} onAskSize={onAskSize} />}
                <PriceVerdict verdict={shop.verdict} className="mt-1.5" />
                {/* A price that is only good until a date says so, or the number reads as permanent when it is not. */}
                <ShopDeal deal={shop.deal} className="mt-2 max-w-xl" />
                {shop.conditional !== null && <Text size="sm" className="text-zinc-500">{shop.conditional}</Text>}
                <div className={cn('mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 @4xl:hidden', small)}>
                    <span className="inline-flex items-center gap-1" data-test="shop-stock">
                        <StockIcon stock={shop.stock} />
                        {shop.stockText}
                    </span>
                    <span aria-hidden="true">·</span>
                    <ShopFreshness freshness={shop.freshness} />
                </div>
            </Cell>
            <Cell className="hidden @4xl:table-cell" data-test="shop-stock-cell">
                <Tooltip content={shop.stockText} decorative>
                    <span className="inline-flex">
                        <StockIcon stock={shop.stock} />
                        <span className="sr-only">{shop.stockText}</span>
                    </span>
                </Tooltip>
            </Cell>
            <Cell className="hidden @4xl:table-cell"><ShopFreshness freshness={shop.freshness} /></Cell>
            <Cell className="text-end">
                <RowMenu shop={shop} onEdit={onEdit} onRemove={onRemove} />
            </Cell>
        </tr>
    );
}

/** Per unit first: the figure the shops are compared on. The pack price beneath it is what the shop charges. */
function PricePerUnit({ shop, pack, hint, onAskSize }: { shop: ShopRow; pack: NonNullable<ShopRow['pack']>; hint: string | null; onAskSize: Actions['onAskSize'] }): ReactElement {
    return (
        <>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-medium text-zinc-900 sm:text-sm dark:text-zinc-100">
                <UnitPrice unitPrice={shop.unitPrice} hint={hint} />
                {shop.asksPackSize && <AskSizeButton shop={shop} onAskSize={onAskSize} className="text-base sm:text-sm" />}
                {/* Marked whichever price the headline leads with: the table is sorted per unit. */}
                {shop.isBestValue && <span className="rounded-full bg-savings/10 px-2 py-0.5 text-xs font-medium text-savings-strong" data-test="best-value-chip">Best value</span>}
            </div>
            {/* The size rides along until the table is wide enough for a column of its own. */}
            <div className={cn('mt-0.5 @2xl:hidden', small)}>
                <Tooltip content={pack.hint}>
                    <span tabIndex={0} className={hintClass}><PackLine line={pack.line} bundle={false} marker={false} /></span>
                </Tooltip>
            </div>
            <div className={cn('mt-0.5 hidden @2xl:block', small)}>
                <Tooltip content={pack.hint}>
                    <span tabIndex={0} className={hintClass} data-test="pack-price-hint">{pack.price}{pack.line.aside !== null && ` · ${pack.line.aside}`}</span>
                </Tooltip>
            </div>
        </>
    );
}

/** The pack price, with a link's note or a price nobody here pays, or the size that is missing. */
function PackPrice({ shop, onAskSize }: { shop: ShopRow; onAskSize: Actions['onAskSize'] }): ReactElement {
    return (
        <>
            <p className="text-base font-medium text-zinc-900 sm:text-sm dark:text-zinc-100"><ShopPrice price={shop.price} /></p>
            {shop.unitPrice !== null && <div className={cn('mt-0.5', small)}><UnitPrice unitPrice={shop.unitPrice} /></div>}
            {shop.asksPackSize && (
                <div className={cn('mt-0.5 flex flex-wrap gap-x-2', small)}>
                    <p>Pack size unknown</p>
                    <AskSizeButton shop={shop} onAskSize={onAskSize} />
                </div>
            )}
        </>
    );
}

function AskSizeButton({ shop, onAskSize, className }: { shop: ShopRow; onAskSize: Actions['onAskSize']; className?: string }): ReactElement {
    return (
        <button
            type="button"
            onClick={() => {
                onAskSize(shop);
            }}
            className={cn('font-medium text-zinc-900 underline underline-offset-4 dark:text-white', className)}
            data-test="ask-pack-size"
        >
            Add the size<span className="sr-only"> for {shop.shop.name}</span>
        </button>
    );
}

const STOCK: Record<Stock, { icon: IconType; className: string }> = {
    in: { icon: CheckCircleIcon, className: 'text-savings-strong' },
    out: { icon: XCircleIcon, className: 'text-amber-600 dark:text-amber-500' },
    unknown: { icon: QuestionMarkCircleIcon, className: 'text-zinc-400' },
};

function StockIcon({ stock }: { stock: Stock }): ReactElement {
    const { icon: Icon, className } = STOCK[stock];

    return <Icon className={cn('size-4 shrink-0', className)} aria-hidden="true" />;
}

function RowMenu({ shop, onEdit, onRemove }: { shop: ShopRow } & Pick<Actions, 'onEdit' | 'onRemove'>): ReactElement {
    return (
        <Menu trigger={<MenuButton id={shopActionsId(shop)} className={buttonClass({ size: 'xs', variant: 'ghost' }, true)} aria-label={`Actions for ${shop.shop.name}`}><EllipsisHorizontalIcon className="size-4" aria-hidden="true" /></MenuButton>}>
            <MenuItem icon={ArrowTopRightOnSquareIcon} href={shop.shop.href} target="_blank" rel={shop.shop.rel}>Open</MenuItem>
            {shop.shop.host !== '' && <MenuItem icon={BuildingStorefrontIcon} href={route('app.products.index', {}, { shop: shop.shop.host })} data-test="shop-products">Your products at this shop</MenuItem>}
            <MenuItem icon={PencilSquareIcon} onSelect={() => {
                onEdit(shop);
            }} data-test="edit-shop">Edit shop</MenuItem>
            <MenuItem icon={ExclamationTriangleIcon} href={shop.reportUrl}>Report a problem</MenuItem>
            <MenuSeparator />
            <MenuItem icon={TrashIcon} danger onSelect={() => {
                onRemove(shop);
            }} data-test="remove-shop">Remove</MenuItem>
        </Menu>
    );
}
