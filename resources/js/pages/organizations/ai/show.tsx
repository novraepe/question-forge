import { Form, Link, useForm, usePoll } from '@inertiajs/react';
import { ArrowLeft, Download, LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    cancel,
    downloadRtf,
    downloadTemplate,
    index,
    retry,
} from '@/routes/organizations/ai';
import { bulkDraft, edit } from '@/routes/organizations/ai/candidates';
import {
    index as questionBank,
    show as showQuestion,
} from '@/routes/organizations/questions';
import { aiProviders, aiStatuses, aiTasks } from '@/types/ai-assistant';
import type { AiStatus, AiTask } from '@/types/ai-assistant';
import { aiCognitiveLevels, aiDifficulties } from '@/types/ai-assistant';
import type { AiCompositionRow } from '@/types/ai-assistant';
import { questionTypes } from '@/types/question';
import type { QuestionType } from '@/types/question';

type Candidate = {
    index: number;
    name: string;
    topic?: string | null;
    question_type: QuestionType;
    difficulty: string | null;
    bloom_level: string | null;
    default_mark: string | null;
    prompt: string;
    answer_summary: [options: string[], key: string];
    warnings: string[];
    errors: string[];
    question_id: string | null;
};

const marks = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 5 });

type BulkDraftResult = {
    saved: number[];
    already_saved: number[];
    skipped: { index: number; errors: string[] }[];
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
    connection_name?: string | null;
    model: string;
    source: { id: string; name: string; version: number } | null;
    source_version: number | null;
    input_tokens: number | null;
    output_tokens: number | null;
    latency_ms: number | null;
    error_message: string | null;
    can_retry: boolean;
    can_repair: boolean;
    package_ready: boolean;
    mark_total: number | null;
    valid_count: number;
    requested_count: number;
    failed_slots: { first: number; last: number; message: string | null }[];
    candidates: Candidate[];
    template_export: { included: number; skipped: number } | null;
    rationale: string | null;
    warnings: string[];
    report: Report | null;
    progress: {
        total: number;
        rows: (AiCompositionRow & {
            completed: number;
            failed: number;
            errors: string[];
        })[];
    } | null;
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
    return <AiJobDetails key={job.id} job={job} />;
}

function AiJobDetails({ job }: { job: Job }) {
    const organization = useOrganization();
    const args: [string, string] = [organization.id, job.id];
    const pending = job.status === 'queued' || job.status === 'processing';
    const bulkForm = useForm({ candidate_indices: [] as number[] });
    const [bulkResult, setBulkResult] = useState<BulkDraftResult | null>(null);
    const eligible =
        job.task === 'generate' && job.package_ready
            ? job.candidates
                  .filter(
                      (item) => !item.question_id && item.errors.length === 0,
                  )
                  .map((item) => item.index)
            : [];
    const savedCount = job.candidates.filter(
        (candidate) => candidate.question_id,
    ).length;
    const selected = bulkForm.data.candidate_indices.filter((index) =>
        eligible.includes(index),
    );
    const allSelected =
        eligible.length > 0 && selected.length === eligible.length;
    const back = index(organization.id, {
        query: { question: job.source?.id },
    });
    const { start, stop } = usePoll(
        2000,
        { only: ['job'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (pending && !bulkForm.processing) {
            start();
        }

        return stop;
    }, [bulkForm.processing, pending, start, stop]);

    function saveSelected() {
        if (selected.length === 0 || bulkForm.processing) {
            return;
        }

        stop();
        bulkForm.transform(() => ({ candidate_indices: selected }));
        bulkForm.submit(bulkDraft(args), {
            preserveScroll: true,
            onSuccess: () => bulkForm.reset(),
            onFlash: (flash) => {
                if (flash.aiBulkDraft) {
                    setBulkResult(flash.aiBulkDraft as BulkDraftResult);
                }
            },
        });
    }

    return (
        <OrganizationPage
            title={aiTasks[job.task]}
            action={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={back}>
                            <ArrowLeft aria-hidden /> Asisten AI
                        </Link>
                    </Button>
                    {job.package_ready && (
                        <Button variant="outline" asChild>
                            <a href={downloadRtf(args).url}>
                                <Download aria-hidden /> Naskah soal RTF
                            </a>
                        </Button>
                    )}
                    {job.template_export &&
                        job.template_export.included > 0 &&
                        (['docx', 'rtf'] as const).map((format) => (
                            <Button key={format} variant="outline" asChild>
                                <a
                                    href={
                                        downloadTemplate([...args, format]).url
                                    }
                                >
                                    <Download aria-hidden /> Template{' '}
                                    {format.toUpperCase()}
                                </a>
                            </Button>
                        ))}
                </div>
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
                    <Badge variant="outline">
                        {job.task === 'generate' &&
                        (job.status === 'completed' ||
                            job.status === 'completed_with_warnings') &&
                        !job.package_ready
                            ? 'Perlu perbaikan'
                            : aiStatuses[job.status]}
                    </Badge>
                    <span className="text-muted-foreground">
                        {job.connection_name && job.connection_name + ' · '}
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
                {job.task === 'generate' && job.requested_count > 0 && (
                    <div className="space-y-1 text-sm">
                        <p className="font-medium" aria-live="polite">
                            {job.valid_count} / {job.requested_count} soal valid
                        </p>
                        {job.mark_total !== null && (
                            <p className="text-muted-foreground">
                                {job.package_ready
                                    ? 'Total bobot hasil AI'
                                    : 'Target bobot'}{' '}
                                {marks.format(job.mark_total)} poin
                            </p>
                        )}
                        {!job.package_ready && (
                            <p className="text-muted-foreground">
                                Penyimpanan draf dan unduhan tersedia setelah
                                semua soal valid.
                            </p>
                        )}
                        <Notes
                            items={job.failed_slots.map(
                                ({ first, last, message }) =>
                                    `Soal ${first === last ? first : `${first}–${last}`}. ${message ?? 'Belum valid.'}`,
                            )}
                        />
                    </div>
                )}
                {job.progress && (
                    <div className="space-y-2 text-sm">
                        <ul className="space-y-2 text-muted-foreground">
                            {job.progress.rows.map((row) => (
                                <li
                                    key={`${row.topic_id ?? ''}:${row.question_type}:${row.difficulty}:${row.cognitive_level}:${row.option_count ?? 'auto'}`}
                                >
                                    {row.topic && (
                                        <>
                                            <span className="font-medium text-foreground">
                                                {row.topic}
                                            </span>
                                            {' · '}
                                        </>
                                    )}
                                    {questionTypes[row.question_type]} ·{' '}
                                    {aiDifficulties[row.difficulty]} ·{' '}
                                    {aiCognitiveLevels[row.cognitive_level]}
                                    {row.option_count &&
                                        ` · ${row.option_count} opsi`}
                                    {' · '}
                                    {row.completed}/{row.count} valid
                                    {row.failed > 0 && ` · ${row.failed} gagal`}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {job.can_retry && (
                    <Form action={retry(args)} className="space-y-2">
                        {({ errors, processing }) => (
                            <>
                                {job.status === 'cancelled' && (
                                    <p className="text-sm text-muted-foreground">
                                        Pengaturan sebelumnya akan dipakai. Soal
                                        yang sudah dihasilkan tetap tersedia.
                                    </p>
                                )}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    {job.can_repair
                                        ? 'Perbaiki hasil'
                                        : job.status === 'cancelled'
                                          ? 'Lanjutkan pembuatan soal'
                                          : 'Coba ulang bagian yang gagal'}
                                </Button>
                                <InputError role="alert" message={errors.ai} />
                            </>
                        )}
                    </Form>
                )}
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

            {(job.candidates.length > 0 ||
                bulkResult ||
                bulkForm.hasErrors) && (
                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">Kandidat soal</h2>
                        {job.task === 'generate' && savedCount > 0 && (
                            <Button asChild>
                                <Link
                                    href={questionBank(organization.id, {
                                        query: { ai_job: job.id },
                                    })}
                                >
                                    Buka {savedCount} soal ini di Bank soal
                                </Link>
                            </Button>
                        )}
                    </div>
                    {job.template_export && (
                        <p className="text-sm text-muted-foreground">
                            {job.template_export.included > 0
                                ? `${job.template_export.included} soal dari hasil AI siap diunduh untuk impor ulang.`
                                : 'Belum ada soal yang siap diunduh sebagai template.'}
                            {job.template_export.skipped > 0 &&
                                ` ${job.template_export.skipped} kandidat perlu dikoreksi dan tidak disertakan.`}
                        </p>
                    )}
                    {eligible.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={bulkForm.processing}
                                onClick={() =>
                                    bulkForm.setData(
                                        'candidate_indices',
                                        allSelected ? [] : eligible,
                                    )
                                }
                            >
                                {allSelected
                                    ? 'Kosongkan pilihan'
                                    : 'Pilih semua yang lolos validasi format'}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                disabled={
                                    selected.length === 0 || bulkForm.processing
                                }
                                onClick={saveSelected}
                            >
                                {bulkForm.processing
                                    ? 'Menyimpan…'
                                    : `Simpan ${selected.length} draf`}
                            </Button>
                        </div>
                    )}
                    <InputError message={Object.values(bulkForm.errors)[0]} />
                    {bulkResult && (
                        <div
                            role="status"
                            className="space-y-2 rounded-lg border p-3 text-sm"
                        >
                            <p>
                                {bulkResult.saved.length} draf baru disimpan
                                {' · '}
                                {bulkResult.already_saved.length} sudah
                                tersimpan
                                {' · '}
                                {bulkResult.skipped.length} dilewati
                            </p>
                            {bulkResult.skipped.length > 0 && (
                                <ul className="list-disc space-y-1 ps-5">
                                    {bulkResult.skipped.map(
                                        ({ index, errors }) => (
                                            <li key={index}>
                                                {job.candidates.find(
                                                    (item) =>
                                                        item.index === index,
                                                )?.name ||
                                                    `Kandidat ${index + 1}`}
                                                {' · '}
                                                {errors.join(' ')}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            )}
                        </div>
                    )}
                    <ol className="space-y-3">
                        {job.candidates.map((candidate) => (
                            <li
                                key={candidate.index}
                                className="space-y-3 rounded-xl border p-4 sm:p-5"
                            >
                                <div className="flex items-start gap-3">
                                    {eligible.includes(candidate.index) && (
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            aria-label={`Pilih kandidat ${candidate.index + 1}`}
                                            checked={selected.includes(
                                                candidate.index,
                                            )}
                                            disabled={bulkForm.processing}
                                            onChange={(event) =>
                                                bulkForm.setData(
                                                    'candidate_indices',
                                                    event.target.checked
                                                        ? [
                                                              ...selected,
                                                              candidate.index,
                                                          ]
                                                        : selected.filter(
                                                              (index) =>
                                                                  index !==
                                                                  candidate.index,
                                                          ),
                                                )
                                            }
                                        />
                                    )}
                                    <div>
                                        <h3 className="font-semibold break-words">
                                            {job.task === 'generate' &&
                                                `${candidate.index + 1}. `}
                                            {candidate.name ||
                                                'Nama soal belum diisi'}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {candidate.topic && (
                                                <>
                                                    {candidate.topic}
                                                    {' · '}
                                                </>
                                            )}
                                            {
                                                questionTypes[
                                                    candidate.question_type
                                                ]
                                            }
                                            {candidate.difficulty &&
                                                ' · ' +
                                                    (aiDifficulties[
                                                        candidate.difficulty as keyof typeof aiDifficulties
                                                    ] ?? candidate.difficulty)}
                                            {candidate.bloom_level &&
                                                ' · ' + candidate.bloom_level}
                                            {candidate.default_mark && (
                                                <>
                                                    {' · Bobot '}
                                                    {marks.format(
                                                        Number(
                                                            candidate.default_mark,
                                                        ),
                                                    )}
                                                </>
                                            )}
                                        </p>
                                    </div>
                                </div>
                                <p className="text-sm break-words whitespace-pre-wrap">
                                    {candidate.prompt}
                                </p>
                                <details className="text-sm">
                                    <summary className="w-fit cursor-pointer rounded-sm py-1 font-medium focus-visible:ring-2 focus-visible:ring-ring">
                                        {candidate.question_type ===
                                            'true_false' ||
                                        candidate.question_type.startsWith(
                                            'multiple_choice',
                                        )
                                            ? 'Lihat opsi dan kunci'
                                            : candidate.question_type ===
                                                'essay'
                                              ? 'Lihat cara penilaian'
                                              : 'Lihat kunci jawaban'}
                                    </summary>
                                    <div className="mt-1 space-y-2 border-t pt-3 break-words">
                                        {candidate.question_id && (
                                            <p className="text-muted-foreground">
                                                Jawaban dari hasil AI. Buka draf
                                                untuk melihat versi yang
                                                disimpan.
                                            </p>
                                        )}
                                        {candidate.answer_summary[0].length >
                                            0 && (
                                            <ul className="space-y-1 whitespace-pre-wrap">
                                                {candidate.answer_summary[0].map(
                                                    (option, index) => (
                                                        <li key={index}>
                                                            {option}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                        <p>
                                            <span className="font-semibold">
                                                {candidate.question_type ===
                                                'essay'
                                                    ? 'Cara penilaian'
                                                    : 'Kunci jawaban'}
                                            </span>
                                            {' · '}
                                            {candidate.answer_summary[1]}
                                        </p>
                                    </div>
                                </details>
                                <Notes
                                    items={[
                                        ...candidate.warnings,
                                        ...candidate.errors,
                                    ]}
                                />
                                {(candidate.question_id ||
                                    job.task !== 'generate' ||
                                    job.package_ready) && (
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
                                )}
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
