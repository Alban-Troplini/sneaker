import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            /** Le lingue tra cui scegliere, ognuna con il suo nome. */
            languages: { code: string; name: string }[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
