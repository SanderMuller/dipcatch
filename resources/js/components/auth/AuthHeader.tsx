import type { ReactElement } from 'react';
import { Heading, Text } from '@/components/ui/Text';

export function AuthHeader({ title, description }: { title: string; description: string }): ReactElement {
    return (
        <div className="flex w-full flex-col text-center">
            <Heading size="xl" level={1}>{title}</Heading>
            <Text className="mt-2">{description}</Text>
        </div>
    );
}
