import { Form, Link, useForm, useHttp } from '@inertiajs/react';
import { ArrowLeft, Copy, Pencil, Sparkles } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { MoodleExportButton } from '@/components/questions/moodle-export-button';
import { Pagination } from '@/components/organizations/pagination';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import {
    QuestionContent,
    QuestionPreview as PreviewDialog,
} from '@/components/questions/question-preview';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as aiAssistant } from '@/routes/organizations/ai';
import {
    action,
    duplicate,
    edit,
    index,
    restore,
    revision as viewRevision,
    review as sendReview,
    show,
} from '@/routes/organizations/questions';
import type { Paginated } from '@/types/organization';
import {
    questionActions,
    questionStatuses,
    questionTypes,
} from '@/types/question';
import type {
    QuestionAction,
    QuestionOption,
    QuestionPreview,
    QuestionStatus,
} from '@/types/question';

type BankQuestion = QuestionPreview & {
    id: string;
    status: QuestionStatus;
    version: number;
    subject: string | null;
    category: string | null;
    author: string | null;
    tags: QuestionOption[];
};

type Revision = {
    id: string;
    version: number;
    change_summary: string;
    previous_status: QuestionStatus | null;
    status: QuestionStatus;
    comment: string | null;
    actor: string | null;
    created_at: string;
};

type Review = {
    reviewer: string | null;
    assigned_to: number | null;
    status: QuestionStatus;
    comments: { id: string; body: string; author: string | null }[];
};

type Props = {
    question: BankQuestion;
    canEdit: boolean;
    canManage: boolean;
    canDuplicate: boolean;
    canReview: boolean;
    canAssign: boolean;
    actions: QuestionAction[];
    tags: QuestionOption[];
    teachers: QuestionOption[];
    sharedWith: number[];
    reviewers: QuestionOption[];
    review: Review | null;
    history: Paginated<Revision> | null;
};

export default function QuestionDetails(props: Props) {
    return <QuestionDetailContent key={props.question.id} {...props} />;
}

function QuestionDetailContent({
    question,
    canEdit,
    canManage,
    canDuplicate,
    canReview,
    canAssign,
    actions,
    tags,
    teachers,
    sharedWith,
    reviewers,
    review,
    history,
}: Props) {
    const organization = useOrganization();
    const key: [string, string] = [organization.id, question.id];
    const [preview, setPreview] = useState<QuestionPreview | null>(null);
    const [previewError, setPreviewError] = useState<string>();
    const revisionRequest = useHttp<Record<string, never>, QuestionPreview>(
        null,
        {},
    );

    async function previewRevision(revisionId: string) {
        setPreviewError(undefined);

        try {
            setPreview(
                await revisionRequest.submit(
                    viewRevision([...key, revisionId]),
                ),
            );
        } catch {
            setPreviewError('Pratinjau revisi gagal dimuat. Coba lagi.');
        }
    }

    return (
        <OrganizationPage
            title={question.name}
            action={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={index(organization.id)}>
                            <ArrowLeft aria-hidden /> Bank soal
                        </Link>
                    </Button>
                    {organization.canAuthor && (
                        <MoodleExportButton
                            selection={{
                                mode: 'selection',
                                question_ids: [question.id],
                            }}
                            label="Ekspor soal"
                        />
                    )}
                    {organization.canAuthor && (
                        <Button variant="outline" asChild>
                            <Link
                                href={aiAssistant(organization.id, {
                                    query: { question: question.id },
                                })}
                            >
                                <Sparkles aria-hidden /> Asisten AI
                            </Link>
                        </Button>
                    )}
                    {canEdit && (
                        <Button asChild>
                            <Link href={edit(key)}>
                                <Pencil aria-hidden /> Ubah soal
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="min-w-0 space-y-5">
                    <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge>{questionStatuses[question.status]}</Badge>
                            <span className="text-sm text-muted-foreground">
                                {questionTypes[question.question_type]} · Nilai{' '}
                                {Number(question.default_mark)} · Penalti{' '}
                                {Number(question.penalty)}
                            </span>
                        </div>
                        <QuestionContent preview={question} />
                    </section>
                    {history && (
                        <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                            <h2 className="font-semibold">Riwayat revisi</h2>
                            <InputError role="alert" message={previewError} />
                            {history.data.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Versi awal akan dicatat saat soal diubah.
                                </p>
                            ) : (
                                <ol className="divide-y">
                                    {history.data.map((revision) => (
                                        <li
                                            key={revision.id}
                                            className="flex flex-wrap items-start justify-between gap-3 py-3"
                                        >
                                            <div className="min-w-0 space-y-1">
                                                <p className="text-sm font-medium">
                                                    Versi {revision.version} ·{' '}
                                                    {revision.change_summary}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {revision.actor ??
                                                        'Akun tidak tercatat'}{' '}
                                                    ·{' '}
                                                    {new Date(
                                                        revision.created_at,
                                                    ).toLocaleString('id-ID')}
                                                </p>
                                                {revision.previous_status && (
                                                    <p className="text-sm">
                                                        {
                                                            questionStatuses[
                                                                revision
                                                                    .previous_status
                                                            ]
                                                        }{' '}
                                                        →{' '}
                                                        {
                                                            questionStatuses[
                                                                revision.status
                                                            ]
                                                        }
                                                    </p>
                                                )}
                                                {revision.comment && (
                                                    <p className="text-sm break-words whitespace-pre-wrap">
                                                        {revision.comment}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    disabled={
                                                        revisionRequest.processing
                                                    }
                                                    onClick={() => {
                                                        void previewRevision(
                                                            revision.id,
                                                        );
                                                    }}
                                                >
                                                    Lihat versi{' '}
                                                    {revision.version}
                                                </Button>
                                                {canEdit &&
                                                    revision.version !==
                                                        question.version && (
                                                        <Form
                                                            action={restore([
                                                                ...key,
                                                                revision.id,
                                                            ])}
                                                            errorBag={
                                                                'restore-' +
                                                                revision.id
                                                            }
                                                            onBefore={() =>
                                                                window.confirm(
                                                                    'Pulihkan isi versi ' +
                                                                        revision.version +
                                                                        ' sebagai draf baru?',
                                                                )
                                                            }
                                                        >
                                                            {({
                                                                processing,
                                                                errors,
                                                            }) => (
                                                                <>
                                                                    <Button
                                                                        variant="outline"
                                                                        size="sm"
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                    >
                                                                        Pulihkan
                                                                        versi{' '}
                                                                        {
                                                                            revision.version
                                                                        }
                                                                    </Button>
                                                                    <InputError
                                                                        message={
                                                                            errors.revision
                                                                        }
                                                                    />
                                                                </>
                                                            )}
                                                        </Form>
                                                    )}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                            <Pagination
                                records={history}
                                pageHref={(page) =>
                                    show(key, { query: { history: page } })
                                }
                            />
                        </section>
                    )}
                </div>

                <aside className="min-w-0 space-y-4">
                    <section className="space-y-3 rounded-xl border p-4">
                        <h2 className="font-semibold">Informasi soal</h2>
                        <dl className="space-y-2 text-sm">
                            <div>
                                <dt className="text-muted-foreground">
                                    Pembuat
                                </dt>
                                <dd>{question.author ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Mata pelajaran
                                </dt>
                                <dd>{question.subject ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Kategori
                                </dt>
                                <dd>{question.category ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Tag</dt>
                                <dd className="mt-1 flex flex-wrap gap-1">
                                    {question.tags.length
                                        ? question.tags.map((tag) => (
                                              <Badge
                                                  key={tag.id}
                                                  variant="outline"
                                              >
                                                  {tag.name}
                                              </Badge>
                                          ))
                                        : '—'}
                                </dd>
                            </div>
                        </dl>
                        {(actions.length > 0 || canDuplicate) && (
                            <div className="space-y-2 border-t pt-3">
                                {actions.map((command) => (
                                    <Form
                                        key={command}
                                        action={action(key)}
                                        errorBag={command}
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value={command}
                                                />
                                                <Button
                                                    variant="outline"
                                                    className="w-full"
                                                    disabled={processing}
                                                >
                                                    {questionActions[command]}
                                                </Button>
                                                <InputError
                                                    message={errors.action}
                                                />
                                            </>
                                        )}
                                    </Form>
                                ))}
                                {canDuplicate && (
                                    <Form
                                        action={duplicate(key)}
                                        errorBag="duplicate"
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <Button
                                                    variant="outline"
                                                    className="w-full"
                                                    disabled={processing}
                                                >
                                                    <Copy aria-hidden />{' '}
                                                    Duplikat
                                                </Button>
                                                <InputError
                                                    message={errors.question}
                                                />
                                            </>
                                        )}
                                    </Form>
                                )}
                            </div>
                        )}
                    </section>
                    {(review || canReview || canAssign) && (
                        <ReviewPanel
                            questionId={question.id}
                            review={review}
                            canReview={canReview}
                            canAssign={canAssign}
                            reviewers={reviewers}
                        />
                    )}
                    {canEdit && (
                        <SelectionPanel
                            key={'tags-' + question.version}
                            name="tags"
                            questionId={question.id}
                            options={tags}
                            selected={question.tags.map((tag) =>
                                String(tag.id),
                            )}
                        />
                    )}
                    {canManage && (
                        <SelectionPanel
                            key={'share-' + sharedWith.join('/')}
                            name="share"
                            questionId={question.id}
                            options={teachers}
                            selected={sharedWith.map(String)}
                        />
                    )}
                </aside>
            </div>
            <PreviewDialog preview={preview} onClose={() => setPreview(null)} />
        </OrganizationPage>
    );
}

function SelectionPanel({
    name,
    questionId,
    options,
    selected,
}: {
    name: 'tags' | 'share';
    questionId: string;
    options: QuestionOption[];
    selected: string[];
}) {
    const organization = useOrganization();
    const form = useForm({ ids: selected });
    const isTags = name === 'tags';

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) =>
            isTags
                ? { action: 'replace_tags', tag_ids: data.ids }
                : { action: 'share', user_ids: data.ids.map(Number) },
        );
        form.submit(action([organization.id, questionId]), {
            preserveScroll: true,
            errorBag: name,
        });
    }

    return (
        <form onSubmit={save} className="space-y-2 rounded-xl border p-4">
            <QuestionField label={isTags ? 'Ubah tag' : 'Bagikan kepada guru'}>
                {(id) => (
                    <QuestionSelect
                        id={id}
                        multiple
                        size={Math.max(2, Math.min(5, options.length))}
                        className="h-auto"
                        value={form.data.ids}
                        onChange={(event) =>
                            form.setData(
                                'ids',
                                Array.from(
                                    event.target.selectedOptions,
                                    (option) => option.value,
                                ),
                            )
                        }
                    >
                        {options.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.name}
                            </option>
                        ))}
                    </QuestionSelect>
                )}
            </QuestionField>
            {!isTags && (
                <p className="text-xs text-muted-foreground">
                    Guru yang dipilih dapat melihat dan menyalin soal.
                </p>
            )}
            <InputError
                message={
                    (form.errors as Record<string, string | undefined>)[
                        isTags ? 'tag_ids' : 'user_ids'
                    ]
                }
            />
            <Button
                variant="outline"
                size="sm"
                disabled={form.processing || !form.isDirty}
            >
                {isTags ? 'Simpan tag' : 'Simpan akses'}
            </Button>
        </form>
    );
}

function ReviewPanel({
    questionId,
    review,
    canReview,
    canAssign,
    reviewers,
}: {
    questionId: string;
    review: Review | null;
    canReview: boolean;
    canAssign: boolean;
    reviewers: QuestionOption[];
}) {
    const organization = useOrganization();
    const request = sendReview([organization.id, questionId]);
    const decision = useForm({ action: 'comment', comment: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        decision.submit(request, {
            preserveScroll: true,
            errorBag: 'decision',
            onSuccess: () => decision.reset(),
        });
    }

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="font-semibold">Review</h2>
            {review && (
                <p className="text-sm text-muted-foreground">
                    {review.reviewer ?? 'Reviewer tidak tersedia'} ·{' '}
                    {questionStatuses[review.status]}
                </p>
            )}
            {review?.comments.length ? (
                <ul className="space-y-2">
                    {review.comments.map((comment) => (
                        <li
                            key={comment.id}
                            className="rounded-md bg-muted p-2 text-sm"
                        >
                            <p className="font-medium">
                                {comment.author ?? 'Akun tidak tersedia'}
                            </p>
                            <p className="break-words whitespace-pre-wrap">
                                {comment.body}
                            </p>
                        </li>
                    ))}
                </ul>
            ) : null}
            {canAssign && (
                <Form
                    key={review?.assigned_to}
                    action={request}
                    errorBag="assign"
                    className="space-y-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <input type="hidden" name="action" value="assign" />
                            <QuestionField
                                label="Reviewer"
                                error={errors.reviewer_id}
                            >
                                {(id) => (
                                    <QuestionSelect
                                        id={id}
                                        name="reviewer_id"
                                        defaultValue={review?.assigned_to ?? ''}
                                        required
                                    >
                                        <option value="">Pilih reviewer</option>
                                        {reviewers.map((reviewer) => (
                                            <option
                                                key={reviewer.id}
                                                value={reviewer.id}
                                            >
                                                {reviewer.name}
                                            </option>
                                        ))}
                                    </QuestionSelect>
                                )}
                            </QuestionField>
                            <InputError message={errors.action} />
                            <Button
                                size="sm"
                                disabled={processing || reviewers.length === 0}
                            >
                                Tugaskan reviewer
                            </Button>
                            {reviewers.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    Tambahkan anggota dengan peran Reviewer.
                                </p>
                            )}
                        </>
                    )}
                </Form>
            )}
            {canReview && (
                <form onSubmit={submit}>
                    <fieldset
                        disabled={decision.processing}
                        className="space-y-2"
                    >
                        <QuestionField
                            label="Tindakan review"
                            error={decision.errors.action}
                        >
                            {(id) => (
                                <QuestionSelect
                                    id={id}
                                    value={decision.data.action}
                                    onChange={(event) =>
                                        decision.setData(
                                            'action',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="comment">
                                        Tambahkan komentar
                                    </option>
                                    <option value="request_revision">
                                        Minta revisi
                                    </option>
                                    <option value="approve">
                                        Setujui soal
                                    </option>
                                </QuestionSelect>
                            )}
                        </QuestionField>
                        <QuestionField
                            label="Catatan review"
                            error={decision.errors.comment}
                        >
                            {(id) => (
                                <textarea
                                    id={id}
                                    rows={4}
                                    maxLength={3000}
                                    value={decision.data.comment}
                                    required={
                                        decision.data.action !== 'approve'
                                    }
                                    onChange={(event) =>
                                        decision.setData(
                                            'comment',
                                            event.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                />
                            )}
                        </QuestionField>
                        <Button size="sm" disabled={decision.processing}>
                            Kirim review
                        </Button>
                    </fieldset>
                </form>
            )}
        </section>
    );
}
