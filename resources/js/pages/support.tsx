import { ChatBubbleLeftRightIcon, CheckCircleIcon, ExclamationTriangleIcon, LifebuoyIcon, PaperAirplaneIcon, ShoppingBagIcon } from '@heroicons/react/20/solid';
import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import type { IconType } from '@/components/ui/Button';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Card } from '@/components/ui/Card';
import { RadioList } from '@/components/ui/Choice';
import { ErrorText, Field } from '@/components/ui/Field';
import { Input, Textarea } from '@/components/ui/Input';
import { Heading, Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';

type RequestType = 'feedback' | 'shop_request' | 'shop_issue' | 'support';

type Props = {
    types: Array<{ value: RequestType; label: string; description: string; needsShopUrl: boolean }>;
    /** From the address: a link beside a shop fills in what it is about. */
    prefill: { type: RequestType; shopUrl: string };
};

type FormData = { requestType: RequestType; shopUrl: string; message: string };

/** `form` is an error about sending, not about one of the fields. */
type FormErrors = Partial<Record<keyof FormData | 'form', string>>;

const ICONS: Record<RequestType, IconType> = {
    feedback: ChatBubbleLeftRightIcon,
    shop_request: ShoppingBagIcon,
    shop_issue: ExclamationTriangleIcon,
    support: LifebuoyIcon,
};

export default function Support({ types, prefill }: Props): ReactElement {
    const { user } = usePage().props.auth;
    const [submitted, setSubmitted] = useState(false);
    const form = useForm<FormData>({ requestType: prefill.type, shopUrl: prefill.shopUrl, message: '' });
    const errors: FormErrors = form.errors;
    const needsShopUrl = types.some((type) => type.value === form.data.requestType && type.needsShopUrl);

    const choose = (requestType: RequestType): void => {
        form.setData((data) => ({ ...data, requestType, shopUrl: '' }));
        form.clearErrors();
        setSubmitted(false);
        keepInAddress(requestType);
    };

    const send = (): void => {
        setSubmitted(false);
        form.transform((data) => ({ ...data, shopUrl: needsShopUrl ? data.shopUrl : '' }));
        form.post(route('app.support.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData((data) => ({ ...data, shopUrl: '', message: '' }));
                setSubmitted(true);
                keepInAddress(form.data.requestType);
            },
        });
    };

    return (
        <div className="max-w-4xl">
            <Heading size="xl" level={1} className="tracking-tight">Support</Heading>
            <Text size="lg" className="mt-1 max-w-[60ch] text-pretty text-zinc-600! sm:text-sm dark:text-zinc-400!">Send feedback, request a shop, report a problem, or ask us anything about DipCatch.</Text>

            {submitted && (
                <Callout variant="success" icon={CheckCircleIcon} heading="Message sent" className="mt-6" data-test="support-sent">
                    Thanks. We will reply by email if your message needs an answer.
                </Callout>
            )}

            <Card className="mt-6">
                <form
                    className="space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        send();
                    }}
                >
                    <div className="grid gap-3">
                        <div className="text-sm leading-tight font-medium text-zinc-800 dark:text-white">How can we help?</div>
                        <RadioList
                            cards
                            aria-label="How can we help?"
                            className="sm:grid-cols-2"
                            value={form.data.requestType}
                            onChange={choose}
                            options={types.map(({ value, label, description }) => ({ value, label, description, icon: ICONS[value] }))}
                        />
                        <ErrorText>{errors.requestType}</ErrorText>
                    </div>

                    {needsShopUrl && (
                        <Field label="Shop URL" description="Paste the product page where you want us to look." error={errors.shopUrl}>
                            <Input
                                type="url"
                                name="shopUrl"
                                value={form.data.shopUrl}
                                onValueChange={(value) => {
                                    form.setData('shopUrl', value);
                                }}
                                placeholder="https://shop.example.com/product"
                                required
                                // Only where the page opens on it: choosing a type keeps the focus on the choice.
                                autoFocus={form.data.requestType === prefill.type}
                            />
                        </Field>
                    )}

                    <Field label="Message" description="Tell us what happened, what you expected, or what would make DipCatch better." error={errors.message}>
                        <Textarea
                            name="message"
                            value={form.data.message}
                            onValueChange={(value) => {
                                form.setData('message', value);
                            }}
                            rows={6}
                            maxLength={5000}
                            required
                        />
                    </Field>

                    {errors.form !== undefined && <Callout variant="danger" icon={ExclamationTriangleIcon} role="alert" data-test="support-error">{errors.form}</Callout>}

                    <div className="flex flex-col gap-3 border-t border-zinc-950/5 pt-5 sm:flex-row sm:items-center sm:justify-between dark:border-white/10">
                        {user !== null && <Text size="sm" className="dark:text-zinc-400!">Sending as {user.name} ({user.email})</Text>}
                        <Button type="submit" variant="primary" iconTrailing={PaperAirplaneIcon} loading={form.processing}>Send message</Button>
                    </div>
                </form>
            </Card>
        </div>
    );
}

/** A reload opens on the same choice; the shop page belongs to the link that brought it. */
function keepInAddress(requestType: RequestType): void {
    router.replace({
        url: route('app.support', {}, { type: requestType === 'feedback' ? null : requestType }),
        preserveScroll: true,
        preserveState: true,
    });
}
