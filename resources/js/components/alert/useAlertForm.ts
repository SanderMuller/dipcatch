import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { showRequestError } from '@/lib/failures';
import { isAborted, postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import type { TargetChoice } from '@/lib/unitTarget';
import { choosePack, chosenPack, ownPriceError, parseAmount, pickTarget, startChoice } from '@/lib/unitTarget';
import type { AlertFormData, PackChoice, SuggestedAlert } from '@/types/alert';

type Draft = {
    /** Sent back as it came, so the server knows what the form showed. */
    state: string;
    choice: TargetChoice;
    /** "Remove target", for a target the field cannot show. */
    removesTarget: boolean;
    /** The suggestion, once it was used. */
    keptSuggestion: string | null;
};

type AlertPayload = {
    alert_state: string;
    unit_price_target: string | null;
    pack_shop_id: string | null;
    remove_target: boolean;
    alert_helper: string;
    alert_helper_value: string | null;
    kept_suggestion: string | null;
};

export type AlertForm = {
    alert: AlertFormData;
    /** What the shops sell, in the terms the target is set in. */
    packs: PackChoice[];
    choice: TargetChoice;
    change: (choice: TargetChoice) => void;
    removesTarget: boolean;
    toggleRemoval: () => void;
    suggestion: SuggestedAlert | null;
    applySuggestion: () => void;
    /** Saved at once, apart from the form: it can change the unit the target is in. `onAnswer` gets what is wrong with it, or null. */
    savePackSize: (shopId: string, amount: string, unit: string, onAnswer: (error: string | null) => void) => void;
    savingPackSize: boolean;
    payload: () => AlertPayload;
};

function packsOf(alert: AlertFormData): PackChoice[] {
    return alert.packs.length > 0 ? alert.packs : alert.pinnablePacks;
}

function start(alert: AlertFormData): Draft {
    return { state: alert.state, choice: startChoice(alert.target, alert.packShopId, packsOf(alert)), removesTarget: false, keptSuggestion: null };
}

function payloadOf({ state, choice, removesTarget, keptSuggestion }: Draft, packs: PackChoice[]): AlertPayload {
    const { helper, typed, target, packShopId } = choice;
    // A price that cannot be read goes along as typed, so that saving says so
    // instead of leaving the alert without a target.
    const isUnreadable = helper === 'price' && ownPriceError(choice, packs) !== null;
    const helperAmount = parseAmount(typed);

    return {
        alert_state: state,
        unit_price_target: isUnreadable ? typed : target,
        pack_shop_id: chosenPack(packs, packShopId)?.shopId ?? null,
        remove_target: removesTarget,
        alert_helper: helper,
        alert_helper_value: helper === 'price' || typed.trim() === '' ? null : String(helperAmount ?? typed),
        kept_suggestion: keptSuggestion,
    };
}

/**
 * The state of the price alert fields. It lives with the page, so what was
 * typed is still there after a look at another step. `announce` says what an
 * action did, for the page's status region; `suggestionNote` follows "Alert
 * set to …" there.
 */
export function useAlertForm(alert: AlertFormData | null, announce: (message: string) => void, suggestionNote = ''): AlertForm | null {
    const [draft, setDraft] = useState<Draft | null>(null);
    const [savingPackSize, setSavingPackSize] = useState(false);
    const shownUnit = useRef<string | null | undefined>(undefined);
    const isSizing = useRef(false);
    const [sizedShop, setSizedShop] = useState<string | null>(null);
    const suggestion = useSuggestedAlert(alert, announce);

    // A price check, or a new shop, can move the product to another unit while
    // the form is open. The prices beside the field are then in the new unit,
    // so the target loads again in it too.
    useEffect(() => {
        if (alert === null) {
            return;
        }

        if (shownUnit.current !== undefined && shownUnit.current !== alert.unit) {
            setDraft(null);
        }

        // A size the owner just saved does this too, and says so itself.
        if (shownUnit.current !== undefined && shownUnit.current !== alert.unit && ! isSizing.current) {
            announce(`This product now compares ${alert.comparesIn}. The target field shows it that way.`);
        }

        shownUnit.current = alert.unit;
    }, [alert, announce]);

    // After a size was saved the form starts again, from the target as it is
    // now, on the pack the size was saved for.
    useEffect(() => {
        if (alert === null || sizedShop === null) {
            return;
        }

        const packs = packsOf(alert);
        const fresh = start(alert);

        isSizing.current = false;
        setSizedShop(null);
        setDraft(fresh.choice.packShopId === null && packs.some((pack) => pack.shopId === sizedShop)
            ? { ...fresh, choice: choosePack(fresh.choice, packs, sizedShop) }
            : fresh);
        document.getElementById('pack-choice-question')?.focus();
    }, [alert, sizedShop]);

    if (alert === null) {
        return null;
    }

    const packs = packsOf(alert);
    const current = draft ?? start(alert);

    return {
        alert,
        packs,
        choice: current.choice,
        change: (choice) => {
            setDraft({ ...current, choice });
        },
        removesTarget: current.removesTarget,
        toggleRemoval: () => {
            const removesTarget = ! current.removesTarget;

            setDraft({ ...current, removesTarget, ...(removesTarget ? { choice: pickTarget(current.choice, packs, null) } : {}) });
            announce(removesTarget ? 'Target removed. Save changes to keep it.' : 'Target kept.');
        },
        suggestion,
        applySuggestion: () => {
            if (suggestion === null || suggestion.unitTarget === null) {
                return;
            }

            setDraft({ ...current, choice: pickTarget(current.choice, packs, suggestion.unitTarget), keptSuggestion: suggestion.sealed });
            announce(`Alert set to ${suggestion.unitTarget}.${suggestionNote}`);
        },
        savePackSize: (shopId, amount, unit, onAnswer) => {
            router.patch(route('app.products.shops.pack-size', { product: alert.productId, shop: shopId }), { amount, unit }, {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSavingPackSize(true);
                    isSizing.current = true;
                },
                onSuccess: () => {
                    setSizedShop(shopId);
                    onAnswer(null);
                    announce(amount.trim() === '' ? 'Your size removed.' : 'Size saved.');
                },
                onError: (errors) => {
                    isSizing.current = false;
                    onAnswer(errors['amount'] ?? Object.values(errors)[0] ?? '');
                },
                onFinish: () => {
                    setSavingPackSize(false);
                },
            });
        },
        savingPackSize,
        payload: () => payloadOf(current, packs),
    };
}

/**
 * The suggestion on the page, or the one the AI gave since. The page comes
 * without waiting for the AI: where it still has to look at the product, this
 * asks once. An answer counts for the product it was asked about and for the
 * product it came back with, so a product that changes meanwhile does not make
 * the page ask again and again.
 */
function useSuggestedAlert(alert: AlertFormData | null, announce: (message: string) => void): SuggestedAlert | null {
    // Without a `found` the AI could not be asked.
    const [answer, setAnswer] = useState<{ asked: string | null; found: SuggestedAlert | null } | null>(null);
    const given = alert?.suggestion ?? null;
    const asked = given?.fingerprint ?? null;
    const isAnswered = answer !== null && (answer.asked === asked || answer.found?.fingerprint === asked);
    const productId = given?.checking === true && ! isAnswered ? alert?.productId ?? null : null;

    useEffect(() => {
        if (productId === null) {
            return undefined;
        }

        const request = new AbortController();

        postJson<SuggestedAlert>(route('app.products.alert-suggestion', { product: productId }), {}, request.signal)
            .then((found) => {
                setAnswer({ asked, found });
                announce('Suggested alert updated.');

                if (found.fingerprint !== asked) {
                    router.reload({ only: ['alert'] });
                }
            })
            .catch((error: unknown) => {
                if (! isAborted(error)) {
                    setAnswer({ asked, found: null });
                    showRequestError(error);
                }
            });

        return (): void => {
            request.abort();
        };
    }, [productId, asked, announce]);

    if (given?.checking !== true || ! isAnswered) {
        return given;
    }

    // Without the AI there is still the suggestion from the prices.
    return answer.found ?? { ...given, checking: false };
}
