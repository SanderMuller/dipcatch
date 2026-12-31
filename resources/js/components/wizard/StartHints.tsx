import { ArrowTopRightOnSquareIcon } from '@heroicons/react/16/solid';
import { LightBulbIcon, PuzzlePieceIcon, SparklesIcon } from '@heroicons/react/20/solid';
import type { ReactElement } from 'react';
import { HostTooltip, ShopName } from '@/components/shop/ShopName';
import { ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { route } from '@/lib/routes';
import type { WizardStart } from '@/types/wizard';

/** The getting-started idea the person came from, with shops to look at. */
export function IdeaHint({ idea }: { idea: NonNullable<WizardStart['idea']> }): ReactElement {
    return (
        <Callout icon={LightBulbIcon} heading={idea.label} data-test="tracking-idea-hint">
            Type the product’s name below, or find it at any shop and paste its link. DipCatch reads these shops well:
            <ul role="list" className="mt-2 flex flex-wrap gap-2">
                {idea.shops.map((shop) => (
                    <li key={shop.host} className="text-base/7 sm:text-sm/6">
                        <HostTooltip shop={shop}>
                            <a href={shop.href} target="_blank" rel={shop.rel} className="flex items-center rounded-full bg-paper py-0.5 pr-3 pl-2 font-medium ring-1 ring-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                                <ShopName shop={shop} />
                            </a>
                        </HostTooltip>
                    </li>
                ))}
            </ul>
        </Callout>
    );
}

/** Other ways in, for someone adding many products. */
export function OtherWays({ assistant, extensionUrl }: Pick<WizardStart, 'assistant' | 'extensionUrl'>): ReactElement {
    return (
        <div className="mt-6 space-y-4">
            {extensionUrl !== null && (
                // Not on a touch device: a phone's browser cannot install it.
                <Callout
                    icon={PuzzlePieceIcon}
                    heading="Start tracking from your shop’s site"
                    className="pointer-coarse:hidden"
                    actions={<ButtonLink size="sm" className="h-auto! min-h-8 shrink! whitespace-normal!" iconTrailing={ArrowTopRightOnSquareIcon} href={extensionUrl} target="_blank" rel="noopener noreferrer">Get it from the Chrome Web Store</ButtonLink>}
                    data-test="extension-hint"
                >
                    With the DipCatch extension for Chrome, you can track a product while you look at it in the shop. You don’t have to copy the link.
                </Callout>
            )}

            {/* The assistant runs the same lookup and shows what it found before it saves. */}
            <Callout
                icon={SparklesIcon}
                heading={`Add products and shops from ${assistant ?? 'Claude'}`}
                actions={assistant === null && <ButtonLink size="sm" href={route('app.connections')}>Connect Claude</ButtonLink>}
                data-test="assistant-hint"
            >
                {assistant === null
                    ? 'Connect Claude once, then paste a product link and ask it to track it, or ask it to add a shop to a product you follow. It shows the name and the price it found before it saves anything.'
                    : `${assistant} is connected. Paste a product link and ask it to track it, or ask it to add a shop to a product you follow. It shows the name and the price it found before it saves anything.`}
            </Callout>
        </div>
    );
}
