import { Form, Link, useForm, usePoll } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Pagination } from '@/components/organizations/pagination';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    cancel,
    confirm,
    index,
    retry,
    show,
} from '@/routes/organizations/imports';
import { edit, reject } from '@/routes/organizations/imports/items';
import { show as questionDetails } from '@/routes/organizations/questions';
import {
    answerKeyStatuses,
    importStatuses,
    itemStatuses,
} from '@/types/document-import';
import type { ImportBatchSummary } from '@/types/document-import';
import type { Paginated } from '@/types/organization';
import { questionTypes } from '@/types/question';
import type { QuestionConfig, QuestionType } from '@/types/question';

type Batch = ImportBatchSummary & {
    parsed_questions: number;
    failed_questions: number;
    warnings: string[] | null;
    error_summary: string | null;
    purged_at: string | null;
};

type Item = {
    id: string;
    source_order: number;
    version: number;
    status: keyof typeof itemStatuses;
    question_id: string | null;
    answer_key_status: keyof typeof answerKeyStatuses;
    name: string;
    question_type: QuestionType | null;
    evidence: string;
    prompt: string;
    feedback: string;
    answers: { text: string; fraction: string | null }[];
    matching_pairs: NonNullable<QuestionConfig['matching_pairs']>;
    warnings: string[];
    errors: Record<string, string>;
};

export default function ImportBatchPage(props: {
    batch: Batch;
    items: Paginated<Item>;
}) {
    return (
        <BatchContent
            key={props.batch.id + '/' + props.items.current_page}
            {...props}
        />
    );
}

function BatchContent({
    batch,
    items,
}: {
    batch: Batch;
    items: Paginated<Item>;
}) {
    const organization = useOrganization();
    const args: [string, string] = [organization.id, batch.id];
    const active = batch.status === 'queued' || batch.status === 'processing';
    const form = useForm({ items: [] as { id: string; version: number }[] });
    const { start, stop } = usePoll(
        2000,
        { only: ['batch', 'items'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (active) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [active, start, stop]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform(() => ({ items: selected }));
        if (selected.length === 0) {
            return;
        }
        form.submit(confirm(args), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
            },
        });
    }

    const pending = (item: Item) =>
        batch.status === 'preview_ready' &&
        !['confirmed', 'rejected'].includes(item.status);
    const eligible = items.data.filter(
        (item) => pending(item) && item.status !== 'invalid',
    );
    const selected = form.data.items.filter(({ id, version }) =>
        eligible.some((item) => item.id === id && item.version === version),
    );

    return (
        <OrganizationPage
            title={batch.original_filename}
            action={
                <Button variant="outline" asChild>
                    <Link href={index(organization.id)}>
                        <ArrowLeft aria-hidden /> Impor dokumen
                    </Link>
                </Button>
            }
        >
            <section className="space-y-3 rounded-xl border p-4">
                <div className="flex flex-wrap items-center gap-3">
                    {active && (
                        <LoaderCircle
                            aria-hidden
                            className="size-4 animate-spin"
                        />
                    )}
                    <Badge variant="outline">
                        {importStatuses[batch.status]}
                    </Badge>
                    {batch.total_questions > 0 && (
                        <p className="text-sm text-muted-foreground">
                            {batch.total_questions} bagian soal ·{' '}
                            {batch.failed_questions} perlu dikoreksi
                        </p>
                    )}
                </div>
                <InputError
                    role="alert"
                    message={batch.error_summary ?? undefined}
                />
                {batch.warnings?.length ? (
                    <ul className="list-disc space-y-1 ps-5 text-sm">
                        {batch.warnings.map((warning) => (
                            <li key={warning}>{warning}</li>
                        ))}
                    </ul>
                ) : null}
                {batch.purged_at && (
                    <p className="text-sm text-muted-foreground">
                        Masa simpan berkas sumber dan kutipan telah berakhir.
                    </p>
                )}
                {(active ||
                    (batch.status === 'failed' && !batch.purged_at)) && (
                    <Form action={active ? cancel(args) : retry(args)}>
                        {({ processing, errors }) => (
                            <>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    {active ? 'Batalkan impor' : 'Coba ulangi'}
                                </Button>
                                <InputError message={errors.import} />
                            </>
                        )}
                    </Form>
                )}
            </section>

            {eligible.length > 0 && (
                <form
                    onSubmit={submit}
                    className="flex flex-wrap items-center gap-3 rounded-xl border p-4"
                >
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={selected.length === eligible.length}
                            onChange={(event) =>
                                form.setData(
                                    'items',
                                    event.target.checked
                                        ? eligible.map(({ id, version }) => ({
                                              id,
                                              version,
                                          }))
                                        : [],
                                )
                            }
                        />
                        Pilih item yang siap di halaman ini
                    </label>
                    <Button
                        className="sm:ml-auto"
                        disabled={form.processing || selected.length === 0}
                    >
                        Konfirmasi {selected.length} soal
                    </Button>
                    <InputError role="alert" message={form.errors.items} />
                </form>
            )}

            {items.data.length > 0 && (
                <ol className="space-y-3">
                    {items.data.map((item) => (
                        <li
                            key={item.id}
                            className="space-y-3 rounded-xl border p-4 sm:p-5"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="flex min-w-0 items-start gap-3">
                                    {eligible.some(
                                        ({ id }) => id === item.id,
                                    ) && (
                                        <input
                                            className="mt-1.5"
                                            type="checkbox"
                                            aria-label={
                                                'Pilih soal ' +
                                                item.source_order
                                            }
                                            checked={selected.some(
                                                ({ id }) => id === item.id,
                                            )}
                                            onChange={(event) =>
                                                form.setData(
                                                    'items',
                                                    event.target.checked
                                                        ? [
                                                              ...selected,
                                                              {
                                                                  id: item.id,
                                                                  version:
                                                                      item.version,
                                                              },
                                                          ]
                                                        : selected.filter(
                                                              ({ id }) =>
                                                                  id !==
                                                                  item.id,
                                                          ),
                                                )
                                            }
                                        />
                                    )}
                                    <div className="min-w-0 space-y-1">
                                        <h2 className="font-semibold break-words">
                                            {item.source_order}.{' '}
                                            {item.name || 'Item impor'}
                                        </h2>
                                        {!batch.purged_at && (
                                            <p className="text-sm text-muted-foreground">
                                                {item.question_type
                                                    ? questionTypes[
                                                          item.question_type
                                                      ]
                                                    : 'Tipe belum diketahui'}{' '}
                                                ·{' '}
                                                {
                                                    answerKeyStatuses[
                                                        item.answer_key_status
                                                    ]
                                                }
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <Badge variant="outline">
                                    {itemStatuses[item.status]}
                                </Badge>
                            </div>
                            {item.prompt && (
                                <p className="text-sm break-words whitespace-pre-wrap">
                                    {item.prompt}
                                </p>
                            )}
                            {item.answers.length > 0 && (
                                <ol
                                    aria-label="Jawaban yang terdeteksi"
                                    className="list-decimal space-y-1 ps-5 text-sm break-words"
                                >
                                    {item.answers.map((answer, index) => (
                                        <li key={index}>
                                            {answer.text || 'Jawaban kosong'}
                                            {answer.fraction && (
                                                <span className="ms-2 text-muted-foreground">
                                                    {Number(answer.fraction)}%
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            )}
                            {item.matching_pairs.length > 0 && (
                                <div className="space-y-1 text-sm">
                                    <p className="font-medium">
                                        Pasangan jawaban
                                    </p>
                                    <ol className="list-decimal space-y-1 ps-5 break-words">
                                        {item.matching_pairs.map(
                                            ({ left, right }, index) => (
                                                <li key={index}>
                                                    {left ||
                                                        'Pernyataan kosong'}
                                                    {' → '}
                                                    {right || 'Pasangan kosong'}
                                                </li>
                                            ),
                                        )}
                                    </ol>
                                </div>
                            )}
                            {item.feedback && (
                                <p className="text-sm break-words whitespace-pre-wrap">
                                    <span className="font-medium">
                                        Umpan balik
                                    </span>
                                    {' · '}
                                    {item.feedback}
                                </p>
                            )}
                            {item.warnings.length > 0 && (
                                <ul className="list-disc ps-5 text-sm text-muted-foreground">
                                    {item.warnings.map((warning) => (
                                        <li key={warning}>{warning}</li>
                                    ))}
                                </ul>
                            )}
                            {Object.entries(item.errors).length > 0 && (
                                <ul className="list-disc ps-5 text-sm text-destructive">
                                    {Object.entries(item.errors).map(
                                        ([field, error]) => (
                                            <li key={field}>{error}</li>
                                        ),
                                    )}
                                </ul>
                            )}
                            {item.evidence && (
                                <details>
                                    <summary className="cursor-pointer text-sm font-medium">
                                        Kutipan dokumen sumber
                                    </summary>
                                    <p className="mt-2 rounded-md bg-muted/50 p-3 text-sm break-words whitespace-pre-wrap">
                                        {item.evidence}
                                    </p>
                                </details>
                            )}
                            {pending(item) && (
                                <div className="flex flex-wrap items-end gap-2">
                                    {item.question_type ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={edit([...args, item.id])}
                                            >
                                                Periksa atau koreksi
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Form
                                            action={edit([...args, item.id])}
                                            className="flex flex-wrap items-end gap-2"
                                        >
                                            <QuestionField label="Pilih tipe soal">
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        name="type"
                                                        required
                                                        defaultValue=""
                                                    >
                                                        <option
                                                            value=""
                                                            disabled
                                                        >
                                                            Pilih tipe
                                                        </option>
                                                        {Object.entries(
                                                            questionTypes,
                                                        ).map(
                                                            ([type, name]) => (
                                                                <option
                                                                    key={type}
                                                                    value={type}
                                                                >
                                                                    {name}
                                                                </option>
                                                            ),
                                                        )}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                            <Button variant="outline" size="sm">
                                                Koreksi
                                            </Button>
                                        </Form>
                                    )}
                                    <Form
                                        action={reject([...args, item.id])}
                                        errorBag={'reject-' + item.id}
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <input
                                                    name="version"
                                                    type="hidden"
                                                    value={item.version}
                                                />
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    disabled={processing}
                                                >
                                                    Tolak item
                                                </Button>
                                                <InputError
                                                    message={
                                                        errors.items ??
                                                        errors.version
                                                    }
                                                />
                                            </>
                                        )}
                                    </Form>
                                </div>
                            )}
                            {item.question_id && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={questionDetails([
                                            organization.id,
                                            item.question_id,
                                        ])}
                                    >
                                        Buka soal
                                    </Link>
                                </Button>
                            )}
                        </li>
                    ))}
                </ol>
            )}

            <Pagination
                records={items}
                pageHref={(page) => show(args, { query: { page } })}
            />
        </OrganizationPage>
    );
}
