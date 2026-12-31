/** A row's value in one plan: words, or `true` for a tick and `false` for a dash. */
export type PlanValue = string | boolean;

/** The shape of `App\Http\Web\PlanComparisonPresenter`. */
export type PlanComparisonData = {
    sections: Array<{
        title: string;
        rows: Array<{ label: string; hint: string; free: PlanValue; pro: PlanValue; gain: string | null }>;
    }>;
    freePrice: string;
    price: string;
    yearlyPrice: string | null;
    /** Null when a checkout starts no free trial. */
    trialDays: number | null;
    /** Null while Pro is not on sale. */
    checkoutUrl: string | null;
    yearlyCheckoutUrl: string | null;
};
