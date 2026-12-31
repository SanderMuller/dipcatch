import { CheckIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { ShopName } from '@/components/shop/ShopName';
import { Text } from '@/components/ui/Text';
import type { ShopImage } from '@/types/wizard';

/** The photos the shops reported, to pick from instead of pasting an address. `value` is what the address field holds. */
export function ShopImagePicker({ images, value, onPick }: { images: ShopImage[]; value: string; onPick: (url: string) => void }): ReactElement {
    if (images.length === 0) {
        return <Text size="sm" className="text-zinc-500! dark:text-zinc-400!">Shop images appear here after the next price check of each shop.</Text>;
    }

    return (
        <div>
            <Text size="sm" className="text-zinc-500! dark:text-zinc-400!">Or take one a shop reported:</Text>
            <ul role="list" className="mt-2 flex flex-wrap gap-3">
                {images.map(({ url, shop }) => {
                    const isSelected = value === url;

                    return (
                        <li key={url}>
                            <button
                                type="button"
                                onClick={() => {
                                    onPick(url);
                                }}
                                aria-label={`Use the photo from ${shop.name}`}
                                aria-pressed={isSelected}
                                data-selected={isSelected || undefined}
                                className="relative flex w-24 cursor-pointer flex-col items-center gap-1 rounded-xl bg-white/80 p-2 ring-1 ring-zinc-200 hover:bg-white data-selected:bg-white data-selected:ring-2 data-selected:ring-zinc-900 dark:bg-zinc-900/60 dark:ring-zinc-800 dark:hover:bg-zinc-900 dark:data-selected:bg-zinc-900 dark:data-selected:ring-white"
                            >
                                {isSelected && (
                                    <span className="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-zinc-900 text-white dark:bg-white dark:text-zinc-900" aria-hidden="true">
                                        <CheckIcon className="size-3.5" />
                                    </span>
                                )}
                                <img src={url} alt="" loading="lazy" className="size-16 rounded-lg bg-white object-contain" />
                                <ShopName shop={shop} favicon={false} className="w-full justify-center text-xs text-zinc-500 dark:text-zinc-400" />
                            </button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
