import type { ToastMessage } from '@/lib/toast';
import type { SharedProps } from './shell';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
        flashDataType: {
            toast?: ToastMessage;
            /** The result of an action, for the place on the page that asked for it. */
            message?: string;
        };
    }
}
