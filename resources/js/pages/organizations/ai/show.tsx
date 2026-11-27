import { Form, Link, usePoll } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cancel, index } from '@/routes/organizations/ai';
import { edit } from '@/routes/organizations/ai/candidates';
import { show as showQuestion } from '@/routes/organizations/questions';
import { aiProviders, aiStatuses, aiTasks } from '@/types/ai-assistant';
import type { AiStatus, AiTask } from '@/types/ai-assistant';
import { questionTypes } from '@/types/question';
import type { QuestionType } from '@/types/question';

type Candidate = {
    index: number;
    name: string;
    question_type: QuestionType;
    prompt: string;
    warnings: string[];
    errors: string[];
    question_id: string | null;
};

type Report = {
    summary: string;
    findings: {
        category: string;
        severity: 'low' | 'medium' | 'high';
        message: string;
        suggestion: string;
    }[];
    warnings: string[];
    similar: { id: string; name: string; score: number }[];
};

type Job = {
    id: string;
    task: AiTask;
    status: AiStatus;
    provider: string;
    model: string;
    source: { id: string; name: string; version: number } | null;
    source_version: number | null;
    input_tokens: number | null;
    output_tokens: number | null;
    latency_ms: number | null;
    error_message: string | null;
    candidates: Candidate[];
    rationale: string | null;
    warnings: string[];
    report: Report | null;
};

const severityLabels = { low: 'Rendah', medium: 'Sedang', high: 'Tinggi' };

function Notes({ items }: { items: string[] }) {
    return (
        items.length > 0 && (
            <ul className="list-disc space-y-1 ps-5 text-sm break-words text-muted-foreground">
                {Array.from(new Set(items)).map((note) => (
                    <li key={note}>{note}</li>
                ))}
            </ul>
        )
    );
}

export default function AiJobPage({ job }: { job: Job }) {
    const organization = useOrganization();
    const args: [string, string] = [organization.id, job.id];
    const pending = job.status === 'queued' || job.status === 'processing';
    const back = index(organization.id, {
        query: { question: job.source?.id },
    });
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
            title={aiTasks[job.task]}
            action={
                <Button variant="outline" asChild>
                    <Link href={back}>
                        <ArrowLeft aria-hidden /> Asisten AI
                    </Link>
                </Button>
            }
        >
            <section className="space-y-3 rounded-xl border p-4 sm:p-5">
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    {pending && (
                        <LoaderCircle
                            aria-hidden
                            className="size-4 animate-spin"
                        />
                    )}
                    <Badge variant="outline">{aiStatuses[job.status]}</Badge>
                    <span className="text-muted-foreground">
                        {aiProviders[job.provider]} · {job.model}
                    </span>
                </div>
                {job.source && (
                    <div className="space-y-1 text-sm">
                        <p>
                            <Link
                                className="font-medium underline"
                                href={showQuestion([
                                    organization.id,
                                    job.source.id,
                                ])}
                            >
                                {job.source.name}
                            </Link>
                            {' · '}Versi sumber {job.source_version}
                        </p>
                        {job.source.version !== job.source_version && (
                            <p className="text-muted-foreground">
                                Soal sumber sudah diperbarui sejak permintaan
                                dikirim.
                            </p>
                        )}
                    </div>
                )}
                {job.input_tokens !== null && (
                    <p className="text-sm text-muted-foreground">
                        {job.input_tokens.toLocaleString('id-ID')} token masuk ·{' '}
                        {job.output_tokens?.toLocaleString('id-ID') ?? '—'}{' '}
                        token keluar
                        {job.latency_ms !== null &&
                            ' · ' +
                                job.latency_ms.toLocaleString('id-ID') +
                                ' ms'}
                    </p>
                )}
                <InputError
                    role="alert"
                    message={job.error_message ?? undefined}
                />
                {pending && (
                    <Form action={cancel(args)}>
                        {({ errors, processing }) => (
                            <>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    Batalkan permintaan
                                </Button>
                                <InputError message={errors.ai} />
                            </>
                        )}
                    </Form>
                )}
                {job.rationale && (
                    <p className="text-sm break-words whitespace-pre-wrap">
                        {job.rationale}
                    </p>
                )}
                <Notes items={job.warnings} />
            </section>

            {job.candidates.length > 0 && (
                <section className="space-y-3">
                    <h2 className="font-semibold">Kandidat soal</h2>
                    <ol className="space-y-3">
                        {job.candidates.map((candidate) => (
                            <li
                                key={candidate.index}
                                className="space-y-3 rounded-xl border p-4 sm:p-5"
                            >
                                <div>
                                    <h3 className="font-semibold break-words">
                                        {candidate.name ||
                                            'Nama soal belum diisi'}
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        {questionTypes[candidate.question_type]}
                                    </p>
                                </div>
                                <p className="text-sm break-words whitespace-pre-wrap">
                                    {candidate.prompt}
                                </p>
                                <Notes
                                    items={[
                                        ...candidate.warnings,
                                        ...candidate.errors,
                                    ]}
                                />
                                <Button variant="outline" size="sm" asChild>
                                    {candidate.question_id ? (
                                        <Link
                                            href={showQuestion([
                                                organization.id,
                                                candidate.question_id,
                                            ])}
                                        >
                                            Buka draf
                                        </Link>
                                    ) : (
                                        <Link
                                            href={edit([
                                                ...args,
                                                candidate.index,
                                            ])}
                                        >
                                            Tinjau dan edit
                                        </Link>
                                    )}
                                </Button>
                            </li>
                        ))}
                    </ol>
                </section>
            )}

            {job.report && (
                <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                    <h2 className="font-semibold">Temuan AI</h2>
                    <p className="text-sm break-words whitespace-pre-wrap">
                        {job.report.summary}
                    </p>
                    <ul className="space-y-3">
                        {job.report.findings.map((finding, position) => (
                            <li
                                key={position}
                                className="space-y-1 rounded-lg border p-3 text-sm break-words"
                            >
                                <p className="font-medium">
                                    {finding.category} ·{' '}
                                    {severityLabels[finding.severity]}
                                </p>
                                <p>{finding.message}</p>
                                <p className="text-muted-foreground">
                                    {finding.suggestion}
                                </p>
                            </li>
                        ))}
                    </ul>
                    <Notes items={job.report.warnings} />
                    {job.report.similar.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="font-medium">
                                Kemiripan teks di Bank Soal
                            </h3>
                            <ul className="space-y-1">
                                {job.report.similar.map((match) => (
                                    <li
                                        key={match.id}
                                        className="text-sm break-words"
                                    >
                                        <Link
                                            href={showQuestion([
                                                organization.id,
                                                match.id,
                                            ])}
                                            className="underline"
                                        >
                                            {match.name}
                                        </Link>
                                        {' · '}
                                        {match.score}%
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </section>
            )}
        </OrganizationPage>
    );
}
