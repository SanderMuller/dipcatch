import { SparklesIcon } from '@heroicons/react/16/solid';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { NativeSelect } from '@/components/ui/Select';
import type { OptionGroup } from '@/components/ui/Select';
import { Text, TextLink } from '@/components/ui/Text';
import { Tooltip } from '@/components/ui/Tooltip';
import { showRequestError } from '@/lib/failures';
import { postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import type { AiPrompt } from '@/types/generated';
import { CategorySuggestion } from './CategorySuggestion';

/** What helps a product without a category; null while the AI cannot. */
export type CategoryHelp = {
    canAsk: boolean;
    suggestion: { value: string; label: string } | null;
    aiPrompt: AiPrompt | null;
} | null;

type Props = {
    productId: string;
    value: string;
    onChange: (value: string) => void;
    groups: OptionGroup[];
    help: CategoryHelp;
    /** The suggestion is in the field; the form still has to be saved. */
    onSuggestionUsed: () => void;
    error: string | undefined;
};

export function CategoryField({ productId, value, onChange, groups, help, onSuggestionUsed, error }: Props): ReactElement {
    const [suggestion, setSuggestion] = useState(help?.suggestion ?? null);

    return (
        <FocusRegion className="space-y-4">
            <Field label="Category" error={error}>
                <NativeSelect value={value} onValueChange={onChange} data-test="product-category">
                    <option value="">No category</option>
                    {groups.map((group) => (
                        <optgroup key={group.label} label={group.label}>
                            {group.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                        </optgroup>
                    ))}
                </NativeSelect>
            </Field>

            {help !== null && value === '' && (
                <>
                    <div className="flex flex-wrap items-center gap-3" data-test="category-suggestion">
                        {suggestion === null
                            ? <AskForCategory productId={productId} canAsk={help.canAsk} onSuggested={setSuggestion} />
                            : (
                                <CategorySuggestion
                                    productId={productId}
                                    label={suggestion.label}
                                    onAccept={() => {
                                        onChange(suggestion.value);
                                        setSuggestion(null);
                                        onSuggestionUsed();
                                    }}
                                    onDeclined={() => {
                                        setSuggestion(null);
                                    }}
                                />
                            )}
                    </div>
                    <AiFeaturePrompt prompt={help.aiPrompt} />
                </>
            )}
        </FocusRegion>
    );
}

function AskForCategory({ productId, canAsk, onSuggested }: { productId: string; canAsk: boolean; onSuggested: (suggestion: { value: string; label: string } | null) => void }): ReactElement {
    const [asking, setAsking] = useState(false);
    const [message, setMessage] = useState<string | null>(null);

    if (! canAsk) {
        return (
            <>
                {/* Off, not hidden: the button is the pitch. `aria-disabled`, so a keyboard reaches the reason. */}
                <Tooltip content="Pro suggests a category for you.">
                    <Button size="sm" icon={SparklesIcon} aria-disabled="true">Suggest a category</Button>
                </Tooltip>
                <TextLink href={route('app.pro')} className="text-sm">Get Pro</TextLink>
            </>
        );
    }

    const ask = async (): Promise<void> => {
        setAsking(true);
        setMessage(null);

        try {
            const answer = await postJson<{ suggestion: { value: string; label: string } | null; message: string | null }>(route('app.products.category-suggestion.store', { product: productId }));

            setMessage(answer.message);
            onSuggested(answer.suggestion);
        } catch (error) {
            showRequestError(error);
        } finally {
            setAsking(false);
        }
    };

    return (
        <>
            <Button
                size="sm"
                icon={SparklesIcon}
                aria-disabled={asking || undefined}
                onClick={() => {
                    if (! asking) {
                        void ask();
                    }
                }}
            >
                Suggest a category
            </Button>
            <Text size="sm" role="status" className="text-zinc-500! dark:text-zinc-400!">{asking ? 'Looking at the product…' : message}</Text>
        </>
    );
}
