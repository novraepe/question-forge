import { Link, usePoll } from '@inertiajs/react';
import { ArrowLeft, Download, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { download, index } from '@/routes/organizations/exports';
import { exportModes, exportStatuses } from '@/types/moodle-export';
import type { ExportIssue, ExportSummary } from '@/types/moodle-export';

type Job = ExportSummary & {
    exporter_version: string;
    file_size: number | null;
    warnings: ExportIssue[] | null;
    errors: ExportIssue[] | null;
};

function Diagnostics({
    title,
    items,
}: {
    title: string;
    items: ExportIssue[];
}) {
    return (
        <section className="space-y-3 rounded-xl border p-4 sm:p-5">
            <h2 className="font-semibold">{title}</h2>
            <ul className="divide-y">
                {items.map((item, position) => (
                    <li
                        key={position}
                        className="space-y-1 py-2 text-sm break-words"
                    >
                        <p className="font-medium">
                            {item.name ?? item.question_id ?? 'Berkas ekspor'}
                        </p>
                        <p className="text-muted-foreground">{item.message}</p>
                        <code className="text-xs text-muted-foreground">
                            {item.field}
                        </code>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function MoodleExportDetails({ job }: { job: Job }) {
    const organization = useOrganization();
    const pending = job.status === 'queued' || job.status === 'processing';
    const ready =
        job.status === 'completed' || job.status === 'completed_with_warnings';
    const { start, stop } = usePoll(
        2000,
        { only: ['job'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (pending) {
            start();
        }

        return stop;
    }, [pending, start, stop]);

    return (
        <OrganizationPage
            title="Ekspor Moodle XML"
            action={
                <Button variant="outline" asChild>
                    <Link href={index(organization.id)}>
                        <ArrowLeft aria-hidden /> Riwayat ekspor
                    </Link>
                </Button>
            }
        >
            <section className="space-y-3 rounded-xl border p-4 sm:p-5">
                <div className="flex flex-wrap items-center gap-3">
                    {pending && (
                        <LoaderCircle
                            aria-hidden
                            className="size-4 animate-spin"
                        />
                    )}
                    <Badge variant="outline">
                        {exportStatuses[job.status]}
                    </Badge>
                    <span className="text-sm">
                        {exportModes[job.mode]} · {job.question_count} soal
                    </span>
                </div>
                <p className="text-sm text-muted-foreground">
                    {new Date(job.created_at).toLocaleString('id-ID')} ·{' '}
                    {job.exporter_version}
                </p>
                {ready && (
                    <div className="space-y-2">
                        <Button asChild>
                            <a href={download.url([organization.id, job.id])}>
                                <Download aria-hidden /> Unduh Moodle XML
                            </a>
                        </Button>
                        {job.expires_at && (
                            <p className="text-sm text-muted-foreground">
                                Unduhan tersedia hingga{' '}
                                {new Date(job.expires_at).toLocaleString(
                                    'id-ID',
                                )}
                                .
                            </p>
                        )}
                    </div>
                )}
            </section>
            {job.errors && job.errors.length > 0 && (
                <Diagnostics title="Perbaikan diperlukan" items={job.errors} />
            )}
            {job.warnings && job.warnings.length > 0 && (
                <Diagnostics title="Catatan ekspor" items={job.warnings} />
            )}
        </OrganizationPage>
    );
}
