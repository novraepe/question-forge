import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Building2 } from 'lucide-react';
import { Pagination } from '@/components/organizations/pagination';
import { dashboard } from '@/routes';
import { show } from '@/routes/organizations';
import type { OrganizationSummary, Paginated } from '@/types/organization';

export default function Dashboard({
    organizations,
}: {
    organizations: Paginated<OrganizationSummary>;
}) {
    return (
        <section className="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-8 sm:py-8">
            <Head title="Organisasi" />
            <header className="space-y-1 border-b pb-5">
                <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                    Organisasi
                </h1>
                <p className="text-sm text-muted-foreground">
                    Pilih organisasi untuk membuka ruang kerjanya.
                </p>
            </header>

            {organizations.data.length > 0 ? (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {organizations.data.map((organization) => (
                        <li key={organization.id}>
                            <Link
                                href={show(organization.id)}
                                className="flex min-h-20 items-center gap-4 rounded-xl border bg-card p-4 text-card-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <Building2
                                    className="size-5 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                                <span className="min-w-0 flex-1 font-medium break-words">
                                    {organization.name}
                                </span>
                                <ArrowRight
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <div className="rounded-xl border border-dashed p-6">
                    <h2 className="font-medium">Belum ada organisasi</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Hubungi administrator sekolah untuk menambahkan akun
                        Anda ke organisasi.
                    </p>
                </div>
            )}
            <Pagination
                records={organizations}
                pageHref={(page) => dashboard({ query: { page } })}
            />
        </section>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Organisasi', href: dashboard() }],
};
