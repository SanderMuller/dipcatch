import type { ReactElement } from 'react';

/** Room for a finger around a small button. */
export function TouchArea(): ReactElement {
    return <span className="absolute top-1/2 left-1/2 size-[max(100%,3rem)] -translate-1/2 pointer-fine:hidden" aria-hidden="true" />;
}
