import { CheckIcon, ChevronDownIcon, LightBulbIcon, SparklesIcon } from '@heroicons/react/16/solid';
import { EllipsisHorizontalIcon, EyeSlashIcon } from '@heroicons/react/20/solid';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { Button, buttonClass } from '@/components/ui/Button';
import { GroupedMenu } from '@/components/ui/GroupedMenu';
import { Menu, MenuButton, MenuItem } from '@/components/ui/Menu';
import { Text, TextLink } from '@/components/ui/Text';
import type { OptionGroup } from '@/components/ui/Select';
import { showRequestError } from '@/lib/failures';
import { postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import { besideOthers } from '@/lib/visits';
import type { UncategorisedProduct, UncategorisedProductsData } from '@/types/dashboard';
import { iconButton } from './iconButton';
import { SectionHeading } from './SectionHeading';

const options = { ...besideOthers, only: ['uncategorised'], preserveScroll: true, preserveState: true };

/** A few products without a category, to file in one click. */
export function UncategorisedProducts({ uncategorised }: { uncategorised: UncategorisedProductsData | null }): ReactElement | null {
    if (uncategorised === null) {
        return null;
    }

    return (
        <section className="min-w-0" data-test="category-suggestions">
            <SectionHeading title="Give your products a category" text="With a category, you can filter your product list by it." />

            <ul role="list" className="mt-4 grid gap-3">
                {uncategorised.products.map((product) => (
                    <UncategorisedRow key={product.id} product={product} canSuggest={uncategorised.canSuggest} groups={uncategorised.categoryGroups} />
                ))}
            </ul>

            {uncategorised.hasMore && <TextLink href={route('app.products.index', {}, { category: 'none' })} className="mt-3 inline-block text-sm" data-test="uncategorised-see-all">See all products without a category</TextLink>}
        </section>
    );
}

function UncategorisedRow({ product, canSuggest, groups }: { product: UncategorisedProduct; canSuggest: boolean; groups: OptionGroup[] }): ReactElement {
    const { id, title, suggested } = product;
    const [asking, setAsking] = useState(false);
    const [message, setMessage] = useState<string | null>(null);

    /** The suggestion is kept on the product, so the list shows it once it is read again. */
    const suggest = async (): Promise<void> => {
        setAsking(true);
        setMessage(null);

        try {
            const answer = await postJson<{ message: string | null }>(route('app.products.category-suggestion.store', { product: id }));
            setMessage(answer.message);

            if (answer.message === null) {
                router.reload({ only: options.only });
            }
        } catch (error) {
            showRequestError(error);
        } finally {
            setAsking(false);
        }
    };

    return (
        <li className="rounded-2xl border border-ink/10 bg-paper p-3 dark:border-white/10" data-test="uncategorised-product">
            <div className="flex min-w-0 items-center gap-3">
                <ProductThumb src={product.image} size="size-12" />
                <div className="min-w-0 flex-1">
                    <Link prefetch href={route('app.products.show', { product: id })} className="line-clamp-2 font-medium underline-offset-4 hover:underline">{title}</Link>
                </div>
                <Menu trigger={(
                    <MenuButton className={buttonClass({ size: 'sm', variant: 'ghost', className: iconButton }, true)} aria-label={`Options for ${title}`} data-test="uncategorised-more">
                        <EllipsisHorizontalIcon className="size-4" aria-hidden="true" />
                    </MenuButton>
                )}>
                    <MenuItem icon={EyeSlashIcon} data-test="uncategorised-leave" onSelect={() => {
                        router.delete(route('app.products.category.destroy', { product: id }), options);
                    }}>Leave without a category</MenuItem>
                </Menu>
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-ink/5 pt-2.5 dark:border-white/5">
                {suggested !== null && (
                    <>
                        <p className="flex min-w-0 flex-1 basis-full items-start gap-2 text-sm/6 text-zinc-600 sm:basis-auto dark:text-zinc-300">
                            <LightBulbIcon className="h-lh w-4 shrink-0 text-chart-line dark:text-chart" aria-hidden="true" />
                            <span>Suggested: <span className="font-medium text-zinc-900 dark:text-white">{suggested}</span></span>
                        </p>
                        <Button size="sm" variant="filled" icon={CheckIcon} aria-label={`Use it: ${suggested} for ${title}`} data-test="uncategorised-use-suggestion" onClick={() => {
                            router.post(route('app.products.category.accept', { product: id }), {}, options);
                        }}>Use it</Button>
                    </>
                )}

                {/* A menu, not a select: a choice files the product at once, and a closed select changes its value on a typed letter. */}
                <GroupedMenu
                    size="sm"
                    iconTrailing={ChevronDownIcon}
                    groups={groups.map((group) => ({ label: group.label, items: group.options }))}
                    data-test="uncategorised-choose"
                    menuTest="uncategorised-menu"
                    onChoose={(category) => {
                        router.put(route('app.products.category.update', { product: id }), { category }, options);
                    }}
                >
                    {suggested === null ? 'Choose a category' : 'Something else'}<span className="sr-only"> for {title}</span>
                </GroupedMenu>

                {suggested === null && canSuggest && (
                    <Button size="sm" icon={SparklesIcon} loading={asking} data-test="uncategorised-suggest" onClick={() => {
                        void suggest();
                    }}>Suggest a category<span className="sr-only"> for {title}</span></Button>
                )}
            </div>
            <div role="status">
                {message !== null && <Text size="sm" as="p" className="mt-2 dark:text-zinc-400!" data-test="uncategorised-suggest-message">{message}</Text>}
            </div>
        </li>
    );
}
