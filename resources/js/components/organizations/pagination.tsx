import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types/organization';
import type { RouteDefinition } from '@/wayfinder';

export function Pagination({
    records,
    pageHref,
}: {
    records: Pick<Paginated<unknown>, 'current_page' | 'last_page'>;
    pageHref: (page: number) => RouteDefinition<'get'>;
}) {
    const { current_page: current, last_page: last } = records;

    if (last <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Paginasi"
            className="flex flex-wrap items-center justify-between gap-3 text-sm"
        >
            <span className="text-muted-foreground">
                Halaman {current} dari {last}
            </span>
            <div className="flex gap-2">
                {current > 1 && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={pageHref(current - 1)}>Sebelumnya</Link>
                    </Button>
                )}
                {current < last && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={pageHref(current + 1)}>Berikutnya</Link>
                    </Button>
                )}
            </div>
        </nav>
    );
}
