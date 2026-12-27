import type { createHeadManager, Page, Router } from '@inertiajs/core';
import type { Auth } from '@/types/auth';
import type { FlashToast } from '@/types/ui';

// The app's own Vite variables (set in .env).
declare global {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        /** Shared with every page by HandleInertiaRequests::share(). */
        sharedPageProps: {
            name: string;
            /** Off: gallery only (no Buy button, no Sales menu). */
            shopEnabled: boolean;
            /** Stripe's publishable key while selling is on, else null. */
            stripeKey: string | null;
            /** Whether the store has published a chat answer (shows the chat). */
            chatEnabled: boolean;
            /** Show the "Site under construction" banner. */
            underConstruction: boolean;
            auth: Auth;
        };
        /** Flashed by Inertia::flash() for one response. */
        flashDataType: {
            toast?: FlashToast;
        };
    }
}

declare module 'vue' {
    interface ComponentCustomProperties {
        $inertia: Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
