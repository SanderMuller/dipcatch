import type { ReactElement } from 'react';

export function SessionStatus({ status }: { status: string | null }): ReactElement | null {
    if (status === null || status === '') {
        return null;
    }

    return <div role="status" className="text-center text-sm font-medium text-green-700 dark:text-green-400">{status}</div>;
}
