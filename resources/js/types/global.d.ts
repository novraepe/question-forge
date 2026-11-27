import type { Auth } from '@/types/auth';
import type { OrganizationContext } from '@/types/organization';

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
            sidebarOpen: boolean;
            organizationContext: OrganizationContext | null;
            [key: string]: unknown;
        };
    }
}
