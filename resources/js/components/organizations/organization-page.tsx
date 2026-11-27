import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

export function useOrganization() {
    const { organizationContext } = usePage().props;

    if (!organizationContext) {
        throw new Error('Organization context is missing.');
    }

    return organizationContext;
}

export function OrganizationPage({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    const organization = useOrganization();

    return (
        <section className="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-8 sm:py-8">
            <Head title={title} />
            <header className="flex flex-wrap items-end justify-between gap-4 border-b pb-5">
                <div className="min-w-0 space-y-1">
                    <p className="text-sm text-muted-foreground">
                        {organization.name}
                    </p>
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        {title}
                    </h1>
                </div>
                {action}
            </header>
            {children}
        </section>
    );
}
