import type { ReactElement } from 'react';
import { Heading, Text } from '@/components/ui/Text';

export function SectionHeading({ title, text, size = 'lg' }: { title: string; text: string; size?: 'lg' | 'xl' | undefined }): ReactElement {
    return (
        <>
            <Heading size={size} level={2} className="font-semibold! tracking-tight">{title}</Heading>
            <Text size="sm" as="p" className="mt-0.5 dark:text-zinc-400!">{text}</Text>
        </>
    );
}
