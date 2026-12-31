import { BuildingStorefrontIcon, ChartBarIcon, CheckIcon, ClockIcon, MagnifyingGlassIcon, ShareIcon, ShieldCheckIcon, SparklesIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { CheckoutButton } from '@/components/billing/CheckoutButton';
import { PlanComparison } from '@/components/billing/PlanComparison';
import type { IconType } from '@/components/ui/Button';
import type { PlanComparisonData } from '@/types/billing';

type Props = {
    freeShops: number | null;
    pro: { products: number | null; recheckHours: number; historyDays: number };
    comparison: PlanComparisonData;
};

/** Everything here waits for the account's own switch; none of it runs by itself. */
const AI_HELP = [
    ['Finds more shops', 'Searches the web, comparison sites included, and reads each page before it suggests a shop.'],
    ['Catches the wrong product', 'Warns you when a new shop sells another flavour or pack size.'],
    ['Keeps pack sizes right', 'Checks a page that hides its pack size, so the price per kilo and your alerts stay correct.'],
    ['Suggests a smarter alert price', 'Looks at how deep this product usually goes on sale, and sets the suggestion from that.'],
    ['Sorts your products', 'Files every product into a category, the ones you already follow too.'],
] as const;

const buttonClass = 'inline-flex items-center justify-center rounded-full bg-ink px-6 py-3 text-base font-medium text-paper shadow-md hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:bg-white dark:text-zinc-900 dark:shadow-none dark:hover:bg-zinc-200';

export default function Pro({ freeShops, pro, comparison }: Props): ReactElement {
    const { trialDays, price, yearlyPrice, checkoutUrl, yearlyCheckoutUrl } = comparison;
    const offersTrial = trialDays !== null;
    const buttonLabel = offersTrial ? `Start ${trialDays}-day trial, then ${price} a month` : `Upgrade to Pro: ${price} a month`;
    const yearlyLabel = offersTrial ? `Or ${yearlyPrice} a year after the trial` : `Or ${yearlyPrice} a year`;

    const benefits: Array<{ icon: IconType; title: string; text: string }> = [
        { icon: BuildingStorefrontIcon, title: 'Every shop you like', text: `Compare a product at as many shops as you want. Free stops at ${freeShops}.` },
        { icon: ClockIcon, title: `Checked every ${pro.recheckHours} hours`, text: 'A short deal reaches you the same day, not the day after.' },
        { icon: ChartBarIcon, title: 'Your full price history', text: `${pro.historyDays} days of prices, so you can tell a real low from the usual offer.` },
        { icon: ShieldCheckIcon, title: 'Every price change explained', text: 'Each move of the lowest price, with its price alerts and the wrong prices DipCatch caught.' },
        { icon: ShareIcon, title: 'Public links', text: 'Share a product page with its prices and shops, for a friend or a group chat.' },
        { icon: MagnifyingGlassIcon, title: 'More shops, found for you', text: 'DipCatch searches the web for other shops that sell what you follow, by name and by barcode.' },
    ];

    return (
        <div className="pb-8">
            <section className="pt-4 text-center sm:pt-10">
                <p className="text-base font-medium text-brand sm:text-sm">DipCatch Pro</p>
                <h1 className="mx-auto mt-3 max-w-[30ch] text-3xl font-semibold tracking-tight text-balance text-ink sm:text-5xl dark:text-white">Catch every good price, at every shop</h1>
                <p className="mx-auto mt-5 max-w-[48ch] text-lg text-pretty text-zinc-600 dark:text-zinc-300">
                    Follow up to {pro.products} products at as many shops as you like. DipCatch checks them more often, keeps every price, and tells you what it did.
                </p>

                {checkoutUrl === null
                    ? <p className="mt-8 text-base text-zinc-500 dark:text-zinc-400">Pro is not on sale yet.</p>
                    : (
                        <div className="mt-8 flex flex-col items-center gap-3">
                            <CheckoutButton url={checkoutUrl} className={buttonClass} data-test="pro-page-cta">{buttonLabel}</CheckoutButton>
                            {/* A block that may hold a form: a <p> may not. */}
                            <div className="text-base text-zinc-500 sm:text-sm dark:text-zinc-400">
                                {offersTrial ? 'No charge before the trial ends. Cancel any time.' : 'Cancel any time.'}{' '}
                                {yearlyCheckoutUrl !== null && <CheckoutButton url={yearlyCheckoutUrl} className="font-medium text-ink underline decoration-line underline-offset-4 hover:text-brand dark:text-white">{yearlyLabel}</CheckoutButton>}
                            </div>
                        </div>
                    )}
            </section>

            {/* One width for every block below the hero, so their edges line up as the page scrolls. */}
            <div className="mx-auto mt-16 max-w-5xl space-y-16 sm:mt-20 sm:space-y-20">
                <section aria-labelledby="pro-benefits">
                    <h2 id="pro-benefits" className="sr-only">What Pro adds</h2>
                    <dl className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
                        {benefits.map(({ icon, title, text }) => <Benefit key={title} icon={icon} iconClass="text-brand dark:text-blue-300" title={title} text={text} />)}
                    </dl>
                </section>

                <section className="grid gap-x-10 gap-y-8 rounded-2xl bg-paper p-6 ring-1 ring-line sm:p-10 lg:grid-cols-[2fr_3fr] dark:bg-zinc-900 dark:ring-white/10" aria-labelledby="pro-ai">
                    <div>
                        <p className="flex items-center gap-2 text-base font-medium text-brand sm:text-sm dark:text-blue-300">
                            <SparklesIcon className="size-4 shrink-0" aria-hidden="true" />
                            AI help
                        </p>
                        <h2 id="pro-ai" className="mt-3 max-w-[40ch] text-2xl font-semibold tracking-tight text-balance text-ink dark:text-white">An assistant that checks every shop for you</h2>
                        <p className="mt-3 max-w-[56ch] text-base text-pretty text-zinc-600 dark:text-zinc-400">Each check stays off until you switch it on in your settings. Once it is on, it runs by itself.</p>
                    </div>
                    <dl className="grid gap-x-10 gap-y-6 sm:grid-cols-2">
                        {AI_HELP.map(([title, text]) => <Benefit key={title} icon={CheckIcon} iconClass="text-savings-strong dark:text-savings" title={title} text={text} />)}
                    </dl>
                </section>

                <section aria-labelledby="pro-compare">
                    <div className="mx-auto max-w-3xl">
                        <h2 id="pro-compare" className="text-2xl font-semibold tracking-tight text-balance text-ink dark:text-white">Free and Pro, side by side</h2>
                        <p className="mt-2 max-w-[56ch] text-base text-pretty text-zinc-600 sm:text-sm dark:text-zinc-400">Both plans alert you when a price drops. Pro does more of everything around it.</p>
                    </div>
                    <PlanComparison
                        className="mt-8 max-w-3xl"
                        comparison={comparison}
                        label={offersTrial ? 'Try Pro free' : 'Get Pro'}
                        short={offersTrial ? 'Try free' : 'Get Pro'}
                        yearlyLabel={yearlyLabel}
                    />
                </section>

                {checkoutUrl !== null && (
                    <section className="flex flex-col items-center gap-3 rounded-2xl bg-paper px-6 py-12 text-center ring-1 ring-line dark:bg-zinc-900 dark:ring-white/10">
                        <h2 className="max-w-[40ch] text-2xl font-semibold tracking-tight text-balance text-ink dark:text-white">Try it on the products you already follow</h2>
                        <p className="max-w-[56ch] text-base text-pretty text-zinc-600 dark:text-zinc-300">If you go back to Free, nothing you follow is deleted or stopped.</p>
                        <div className="pt-3">
                            <CheckoutButton url={checkoutUrl} className={buttonClass}>{buttonLabel}</CheckoutButton>
                        </div>
                    </section>
                )}
            </div>
        </div>
    );
}

function Benefit({ icon: Icon, iconClass, title, text }: { icon: IconType; iconClass: string; title: string; text: string }): ReactElement {
    return (
        <div>
            <dt className="flex items-start gap-2 text-base font-semibold text-ink dark:text-white">
                <Icon className={`h-lh w-4 shrink-0 ${iconClass}`} aria-hidden="true" />
                {title}
            </dt>
            <dd className="mt-1 pl-6 text-base text-pretty text-zinc-600 sm:text-sm dark:text-zinc-400">{text}</dd>
        </div>
    );
}
