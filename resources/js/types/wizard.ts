import type { ShopSuggestionsData } from './add-shop';
import type { AlertFormData } from './alert';
import type { AiPrompt } from './product';
import type { ShopLink, ShopName } from './shop';

/** The shapes of `App\Http\Web\WizardPresenter`, `ProductFormPresenter` and `NameSearchPresenter`. */

export type WizardMode = 'url' | 'manual';

export type WizardStep = 1 | 2 | 3;

export type ShopImage = { url: string; shop: ShopName };

/** Step 1 before there is a product. */
export type WizardStart = {
    /** The getting-started idea the person came from, with shops that sell it. */
    idea: { label: string; shops: ShopLink[] } | null;
    /** An assistant that is connected to the account. */
    assistant: string | null;
    /** Null once the extension is in use. */
    extensionUrl: string | null;
};

export type WizardProduct = { id: string; title: string; imageUrl: string; currency: string };

export type WizardShops = {
    list: Array<{ id: string; shop: ShopName; price: string | null }>;
    canAdd: boolean;
    limit: number | null;
    searchesWeb: boolean;
};

/** Which of these are sent depends on the step. */
export type WizardProps = Partial<WizardStart> & {
    mode: WizardMode;
    step: WizardStep;
    product: WizardProduct | null;
    shopImages?: ShopImage[];
    shops?: WizardShops;
    aiPrompt?: AiPrompt | null;
    shopSuggestions?: ShopSuggestionsData;
    alert?: AlertFormData;
};

export type NameSearchRow = {
    title: string;
    url: string;
    shop: ShopName;
    packSize: string | null;
    price: string | null;
    snippet: string | null;
    photo: string | null;
    /** Looked up on the shop's page, so it can turn out to be no photo. */
    fetchedPhoto: string | null;
};

/** What a search for a name found; `link` when the text was a link instead. */
export type NameSearchAnswer = { link: string } | (NameResults & { link: null; announcement: string });

export type NameResults = {
    /** The text that was searched. */
    text: string;
    rows: NameSearchRow[];
    bolFailed: boolean;
    web: { offered: boolean; block: string | null; ticket: string };
};

export type WebSearchAnswer = {
    found: boolean;
    rows: NameSearchRow[];
    note: string | null;
    /** Why the web search is off for this text. */
    block: string | null;
    ticket: string;
    announcement: string;
};
