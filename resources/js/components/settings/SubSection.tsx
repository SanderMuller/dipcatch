import type { ReactElement, ReactNode } from 'react';
import { Heading, Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';

/** A further block on a settings page, under the first form. */
export function SubSection({ heading, subheading, children, className, 'data-test': test }: {
    heading: string;
    subheading: string;
    children: ReactNode;
    className?: string | undefined;
    'data-test'?: string | undefined;
}): ReactElement {
    return (
        <section className={cn('mt-10 space-y-6', className)} data-test={test}>
            <div>
                <Heading level={2}>{heading}</Heading>
                <Text className="mt-2">{subheading}</Text>
            </div>
            {children}
        </section>
    );
}
