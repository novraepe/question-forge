import { Form, Link, useForm } from '@inertiajs/react';
import { ArrowRight, ChevronDown, Download, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { MoodleExportButton } from '@/components/questions/moodle-export-button';
import { MoodleQuizDialog } from '@/components/questions/moodle-quiz-dialog';
import { Pagination } from '@/components/organizations/pagination';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { bulk, create, index, show } from '@/routes/organizations/questions';
import { index as reviewIndex } from '@/routes/organizations/reviews';
import type { MoodleCourse } from '@/types/moodle-export';
import type { Paginated } from '@/types/organization';
import {
    questionActions,
    questionStatuses,
    questionTypes,
} from '@/types/question';
import type {
    QuestionAction,
    QuestionOption,
    QuestionStatus,
    QuestionType,
} from '@/types/question';

type BankQuestion = {
    id: string;
    name: string;
    question_type: QuestionType;
    status: QuestionStatus;
    default_mark: string;
    version: number;
    subject: string | null;
    category: string | null;
    author: string | null;
    tags: QuestionOption[];
    canManage: boolean;
};

type Props = {
    questions: Paginated<BankQuestion> & { total: number };
    filters: Record<string, string | number>;
    subjects: QuestionOption[];
    categories: QuestionOption[];
    tags: QuestionOption[];
    authors: QuestionOption[];
    reviewQueue: boolean;
    requiresReview: boolean;
    moodleCourses: MoodleCourse[];
    aiJob: string | null;
    maxExportQuestions: number;
};

const difficulty = { easy: 'Mudah', medium: 'Sedang', hard: 'Sulit' };
const sorts = {
    updated_desc: 'Terakhir diperbarui',
    updated_asc: 'Pembaruan terlama',
    created_desc: 'Terakhir dibuat',
    created_asc: 'Pembuatan terlama',
    name_asc: 'Nama A–Z',
    name_desc: 'Nama Z–A',
};

function optionsFrom(labels: Record<string, string>): QuestionOption[] {
    return Object.entries(labels).map(([id, name]) => ({ id, name }));
}

export default function QuestionBank(props: Props) {
    const organization = useOrganization();
    return (
        <BankContent
            key={JSON.stringify([
                organization.id,
                props.filters,
                props.reviewQueue,
                props.aiJob,
                props.questions.current_page,
            ])}
            {...props}
        />
    );
}

function BankContent({
    questions,
    filters,
    subjects,
    categories,
    tags,
    authors,
    reviewQueue,
    requiresReview,
    moodleCourses,
    aiJob,
    maxExportQuestions,
}: Props) {
    const organization = useOrganization();
    const bankRoute = reviewQueue ? reviewIndex : index;
    const aiJobQuery = aiJob ? { ai_job: aiJob } : {};
    const [exportScope, setExportScope] = useState<
        'selection' | 'filter' | undefined
    >(aiJob ? 'selection' : undefined);
    const form = useForm({
        question_ids: aiJob
            ? questions.data.map(({ id }) => id)
            : ([] as string[]),
        action: 'category' as QuestionAction,
        category_id: null as string | null,
        subject_id: null as string | null,
        tag_ids: [] as string[],
    });
    const canExport = organization.canAuthor && !reviewQueue;
    const selectable = questions.data
        .filter((question) => question.canManage || canExport)
        .map((question) => question.id);
    const selected = form.data.question_ids.filter((id) =>
        selectable.includes(id),
    );
    const scope = exportScope ?? 'filter';
    const exportCount =
        scope === 'selection' ? selected.length : questions.total;
    const exportDisabled =
        exportCount === 0 || exportCount > maxExportQuestions;
    const packageQuestions =
        scope === 'selection'
            ? questions.data.filter(({ id }) => selected.includes(id))
            : undefined;
    const manageable = new Set(
        questions.data
            .filter((question) => question.canManage)
            .map((question) => question.id),
    );
    const canManageSelection = selected.every((id) => manageable.has(id));
    const allSelected =
        selectable.length > 0 &&
        selectable.every((id) => selected.includes(id));
    const filterOptions = [
        {
            name: 'status',
            label: 'Status',
            options: optionsFrom(questionStatuses),
        },
        {
            name: 'question_type',
            label: 'Tipe soal',
            options: optionsFrom(questionTypes),
        },
        { name: 'subject_id', label: 'Mata pelajaran', options: subjects },
        { name: 'category_id', label: 'Kategori', options: categories },
        { name: 'tag_id', label: 'Tag', options: tags },
        { name: 'created_by', label: 'Pembuat', options: authors },
        {
            name: 'difficulty',
            label: 'Kesulitan',
            options: optionsFrom(difficulty),
        },
        {
            name: 'bloom_level',
            label: 'Taksonomi Bloom',
            options: ['C1', 'C2', 'C3', 'C4', 'C5', 'C6'].map((id) => ({
                id,
                name: id,
            })),
        },
        { name: 'sort', label: 'Urutkan', options: optionsFrom(sorts) },
    ];

    function selectQuestions(ids: string[]) {
        form.setData('question_ids', ids);
        if (ids.length > 0) {
            setExportScope((current) => current ?? 'selection');
        }
    }

    function apply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({ ...data, question_ids: selected }));
        form.submit(bulk(organization.id), {
            preserveScroll: true,
            onSuccess: () => form.setData('question_ids', []),
        });
    }

    return (
        <OrganizationPage
            title={reviewQueue ? 'Antrean review' : 'Bank soal'}
            action={
                organization.canAuthor &&
                !reviewQueue && (
                    <Button asChild>
                        <Link href={create(organization.id)}>
                            <Plus aria-hidden /> Buat soal
                        </Link>
                    </Button>
                )
            }
        >
            {aiJob && (
                <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-3 text-sm">
                    <p>Menampilkan soal dari satu permintaan AI.</p>
                    <Link
                        href={index(organization.id)}
                        className="font-medium underline underline-offset-4"
                    >
                        Lihat semua soal
                    </Link>
                </div>
            )}
            <Form
                action={bankRoute(organization.id)}
                className="space-y-3 rounded-xl border p-4"
            >
                {({ errors, processing }) => (
                    <>
                        {aiJob && (
                            <input type="hidden" name="ai_job" value={aiJob} />
                        )}
                        <div className="flex flex-wrap items-end gap-2">
                            <div className="min-w-0 flex-1 basis-36">
                                <QuestionField
                                    label="Cari soal"
                                    error={errors.q}
                                >
                                    {(id) => (
                                        <Input
                                            id={id}
                                            type="search"
                                            name="q"
                                            defaultValue={filters.q ?? ''}
                                            maxLength={150}
                                            placeholder="Nama atau isi"
                                        />
                                    )}
                                </QuestionField>
                            </div>
                            <Button variant="outline" disabled={processing}>
                                <Search aria-hidden /> Cari
                            </Button>
                            {Object.keys(filters).length > 0 && (
                                <Button variant="ghost" asChild>
                                    <Link
                                        href={bankRoute(organization.id, {
                                            query: aiJobQuery,
                                        })}
                                    >
                                        Reset
                                    </Link>
                                </Button>
                            )}
                        </div>
                        <details
                            open={
                                Object.keys(filters).some((key) => key !== 'q')
                                    ? true
                                    : undefined
                            }
                        >
                            <summary className="cursor-pointer text-sm font-medium">
                                Filter lanjutan
                            </summary>
                            <div className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                {filterOptions.map(
                                    ({ name, label, options }) => (
                                        <QuestionField
                                            key={name}
                                            label={label}
                                            error={errors[name]}
                                        >
                                            {(id) => (
                                                <QuestionSelect
                                                    id={id}
                                                    name={name}
                                                    defaultValue={
                                                        filters[name] ?? ''
                                                    }
                                                >
                                                    {name !== 'sort' && (
                                                        <option value="">
                                                            Semua
                                                        </option>
                                                    )}
                                                    {options.map((option) => (
                                                        <option
                                                            key={option.id}
                                                            value={option.id}
                                                        >
                                                            {option.name}
                                                        </option>
                                                    ))}
                                                </QuestionSelect>
                                            )}
                                        </QuestionField>
                                    ),
                                )}
                                {['from', 'to'].map((name) => (
                                    <QuestionField
                                        key={name}
                                        label={
                                            name === 'from'
                                                ? 'Dibuat sejak'
                                                : 'Dibuat sampai'
                                        }
                                        error={errors[name]}
                                    >
                                        {(id) => (
                                            <Input
                                                id={id}
                                                type="date"
                                                name={name}
                                                defaultValue={
                                                    filters[name] ?? ''
                                                }
                                            />
                                        )}
                                    </QuestionField>
                                ))}
                            </div>
                        </details>
                    </>
                )}
            </Form>

            <section
                aria-labelledby="question-results-heading"
                className="@container overflow-clip rounded-xl border"
            >
                <Collapsible>
                    <header className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 @md:px-5">
                        <div className="min-w-0">
                            <h2
                                id="question-results-heading"
                                className="font-semibold"
                            >
                                Daftar soal
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {questions.total} soal
                            </p>
                        </div>
                        {canExport && questions.total > 0 && (
                            <CollapsibleTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="group min-h-10"
                                >
                                    <Download
                                        aria-hidden
                                        className="hidden @xs:block"
                                    />
                                    Ekspor Moodle
                                    <ChevronDown
                                        aria-hidden
                                        className="size-4 group-data-[state=open]:rotate-180"
                                    />
                                </Button>
                            </CollapsibleTrigger>
                        )}
                    </header>
                    {canExport && questions.total > 0 && (
                        <CollapsibleContent className="space-y-3 border-t bg-muted/30 px-4 py-3 @md:px-5">
                            <fieldset className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                                <legend className="mb-2 text-muted-foreground">
                                    Soal yang akan diekspor
                                </legend>
                                <label className="inline-flex min-h-9 cursor-pointer items-center gap-2 has-disabled:cursor-default has-disabled:text-muted-foreground">
                                    <input
                                        className="size-4 shrink-0 accent-primary"
                                        type="radio"
                                        name="export-scope"
                                        checked={scope === 'selection'}
                                        disabled={selected.length === 0}
                                        onChange={() =>
                                            setExportScope('selection')
                                        }
                                    />
                                    Soal terpilih ({selected.length})
                                </label>
                                <label className="inline-flex min-h-9 cursor-pointer items-center gap-2 has-disabled:cursor-default has-disabled:text-muted-foreground">
                                    <input
                                        className="size-4 shrink-0 accent-primary"
                                        type="radio"
                                        name="export-scope"
                                        checked={scope === 'filter'}
                                        onChange={() =>
                                            setExportScope('filter')
                                        }
                                    />
                                    Seluruh hasil filter ({questions.total})
                                </label>
                            </fieldset>
                            {exportCount > maxExportQuestions && (
                                <p className="text-sm text-muted-foreground">
                                    Maksimal {maxExportQuestions} soal per
                                    ekspor. Persempit filter atau pilih soal.
                                </p>
                            )}
                            <div className="flex flex-wrap items-start gap-2">
                                <MoodleExportButton
                                    selection={
                                        scope === 'selection' || aiJob
                                            ? {
                                                  mode: 'selection',
                                                  question_ids:
                                                      scope === 'selection'
                                                          ? selected
                                                          : selectable,
                                              }
                                            : { mode: 'filter', filters }
                                    }
                                    label="Bank soal Moodle (.xml)"
                                    disabled={exportDisabled}
                                />
                                {moodleCourses.length > 0 && (
                                    <MoodleQuizDialog
                                        key={
                                            packageQuestions
                                                ?.map(
                                                    ({ id, version }) =>
                                                        `${id}:${version}`,
                                                )
                                                .join(',') ?? 'filter'
                                        }
                                        courses={moodleCourses}
                                        questions={packageQuestions}
                                        disabled={exportDisabled}
                                    />
                                )}
                            </div>
                        </CollapsibleContent>
                    )}
                </Collapsible>

                {selectable.length > 0 && (
                    <div className="border-t bg-muted/30 px-4 @md:px-5">
                        <div className="flex flex-wrap items-center justify-between gap-x-3">
                            <label className="inline-flex min-h-10 cursor-pointer items-center gap-2 text-sm">
                                <input
                                    className="size-4 shrink-0 accent-primary"
                                    type="checkbox"
                                    checked={allSelected}
                                    ref={(input) => {
                                        if (input) {
                                            input.indeterminate =
                                                selected.length > 0 &&
                                                !allSelected;
                                        }
                                    }}
                                    onChange={(event) =>
                                        selectQuestions(
                                            event.target.checked
                                                ? selectable
                                                : [],
                                        )
                                    }
                                />
                                Pilih semua di halaman ini
                            </label>
                            <span
                                aria-live="polite"
                                className="text-sm text-muted-foreground"
                            >
                                {selected.length > 0
                                    ? `${selected.length} dipilih`
                                    : ''}
                            </span>
                        </div>
                        {selected.length > 0 && canManageSelection && (
                            <details className="group">
                                <summary className="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-md py-1 text-sm font-medium hover:underline focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden">
                                    Kelola soal terpilih
                                    <ChevronDown
                                        aria-hidden
                                        className="size-4 group-open:rotate-180"
                                    />
                                </summary>
                                <form
                                    onSubmit={apply}
                                    className="space-y-3 border-t py-3"
                                >
                                    <div className="grid items-end gap-3 @xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                                        <QuestionField
                                            label="Tindakan massal"
                                            error={form.errors.action}
                                        >
                                            {(id) => (
                                                <QuestionSelect
                                                    id={id}
                                                    value={form.data.action}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'action',
                                                            event.target
                                                                .value as QuestionAction,
                                                        )
                                                    }
                                                >
                                                    {Object.entries(
                                                        questionActions,
                                                    )
                                                        .filter(
                                                            ([key]) =>
                                                                key !==
                                                                    'approve_direct' ||
                                                                !requiresReview,
                                                        )
                                                        .map(([key, label]) => (
                                                            <option
                                                                key={key}
                                                                value={key}
                                                            >
                                                                {label}
                                                            </option>
                                                        ))}
                                                </QuestionSelect>
                                            )}
                                        </QuestionField>
                                        {form.data.action === 'category' && (
                                            <QuestionField
                                                label="Kategori tujuan"
                                                error={form.errors.category_id}
                                            >
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        value={
                                                            form.data
                                                                .category_id ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'category_id',
                                                                event.target
                                                                    .value ||
                                                                    null,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            Tanpa kategori
                                                        </option>
                                                        {categories.map(
                                                            (category) => (
                                                                <option
                                                                    key={
                                                                        category.id
                                                                    }
                                                                    value={
                                                                        category.id
                                                                    }
                                                                >
                                                                    {
                                                                        category.name
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                        )}
                                        {form.data.action === 'subject' && (
                                            <QuestionField
                                                label="Mata pelajaran tujuan"
                                                error={form.errors.subject_id}
                                            >
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        value={
                                                            form.data
                                                                .subject_id ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'subject_id',
                                                                event.target
                                                                    .value ||
                                                                    null,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            Tanpa mata pelajaran
                                                        </option>
                                                        {subjects.map(
                                                            (subject) => (
                                                                <option
                                                                    key={
                                                                        subject.id
                                                                    }
                                                                    value={
                                                                        subject.id
                                                                    }
                                                                >
                                                                    {
                                                                        subject.name
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                        )}
                                        {form.data.action === 'tag' && (
                                            <QuestionField
                                                label="Tag yang ditambahkan"
                                                error={form.errors.tag_ids}
                                            >
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        multiple
                                                        className="h-auto"
                                                        size={3}
                                                        value={
                                                            form.data.tag_ids
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'tag_ids',
                                                                Array.from(
                                                                    event.target
                                                                        .selectedOptions,
                                                                    (tag) =>
                                                                        tag.value,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        {tags.map((tag) => (
                                                            <option
                                                                key={tag.id}
                                                                value={tag.id}
                                                            >
                                                                {tag.name}
                                                            </option>
                                                        ))}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                        )}
                                        <Button
                                            className="justify-self-start"
                                            disabled={form.processing}
                                        >
                                            Terapkan
                                        </Button>
                                    </div>
                                    <InputError
                                        message={form.errors.question_ids}
                                        role="alert"
                                    />
                                </form>
                            </details>
                        )}
                    </div>
                )}

                {questions.data.length > 0 ? (
                    <ul className="divide-y border-t">
                        {questions.data.map((question) => (
                            <QuestionBankRow
                                key={question.id}
                                question={question}
                                organizationId={organization.id}
                                showSelection={selectable.length > 0}
                                canSelect={question.canManage || canExport}
                                selected={selected.includes(question.id)}
                                onSelect={(checked) =>
                                    selectQuestions(
                                        checked
                                            ? [...selected, question.id]
                                            : selected.filter(
                                                  (id) => id !== question.id,
                                              ),
                                    )
                                }
                            />
                        ))}
                    </ul>
                ) : (
                    <p className="border-t px-4 py-6 text-sm text-muted-foreground @md:px-5">
                        {reviewQueue
                            ? 'Belum ada soal dalam antrean review ini.'
                            : 'Tidak ada soal yang cocok.'}
                    </p>
                )}
                {questions.last_page > 1 && (
                    <div className="border-t px-4 py-3 @md:px-5">
                        <Pagination
                            records={questions}
                            pageHref={(page) =>
                                bankRoute(organization.id, {
                                    query: { ...filters, ...aiJobQuery, page },
                                })
                            }
                        />
                    </div>
                )}
            </section>
        </OrganizationPage>
    );
}

function QuestionBankRow({
    question,
    organizationId,
    showSelection,
    canSelect,
    selected,
    onSelect,
}: {
    question: BankQuestion;
    organizationId: string;
    showSelection: boolean;
    canSelect: boolean;
    selected: boolean;
    onSelect: (checked: boolean) => void;
}) {
    return (
        <li
            data-selected={selected}
            className="flex items-start gap-1 px-2 py-1 first:pt-2 last:pb-2 data-[selected=true]:bg-muted @md:px-3"
        >
            {canSelect ? (
                <label className="inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-md hover:bg-accent">
                    <input
                        type="checkbox"
                        aria-label={`Pilih ${question.name}`}
                        className="size-4 accent-primary"
                        checked={selected}
                        onChange={(event) => onSelect(event.target.checked)}
                    />
                </label>
            ) : showSelection ? (
                <span className="w-11 shrink-0" />
            ) : null}
            <Link
                href={show([organizationId, question.id])}
                className="group grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_1rem] items-start gap-x-3 gap-y-1 rounded-md p-2 hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden @2xl:grid-cols-[minmax(0,1fr)_8rem_1rem]"
            >
                <span className="col-start-1 row-start-1 font-semibold wrap-anywhere underline-offset-4 group-hover:underline">
                    {question.name}
                </span>
                <Badge
                    className="col-start-1 row-start-2 self-center @2xl:col-start-2 @2xl:row-start-1"
                    variant={
                        question.status === 'approved' ? 'secondary' : 'outline'
                    }
                >
                    {questionStatuses[question.status]}
                </Badge>
                <span className="col-span-2 row-start-3 flex min-w-0 flex-col gap-1.5 @2xl:col-span-1 @2xl:row-start-2">
                    <span className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 text-sm text-muted-foreground">
                        <span className="font-medium wrap-anywhere text-foreground/80">
                            {questionTypes[question.question_type]}
                        </span>
                        {question.subject && (
                            <span className="wrap-anywhere">
                                {question.subject}
                            </span>
                        )}
                        {question.category && (
                            <span className="wrap-anywhere">
                                Kategori {question.category}
                            </span>
                        )}
                        {question.author && (
                            <span className="wrap-anywhere">
                                Oleh {question.author}
                            </span>
                        )}
                    </span>
                    {question.tags.length > 0 && (
                        <span className="flex flex-wrap gap-1">
                            {question.tags.map((tag) => (
                                <Badge
                                    key={tag.id}
                                    variant="outline"
                                    className="max-w-full justify-start text-left wrap-anywhere whitespace-normal"
                                >
                                    {tag.name}
                                </Badge>
                            ))}
                        </span>
                    )}
                </span>
                <ArrowRight
                    aria-hidden
                    className="col-start-2 row-start-1 size-4 self-center text-muted-foreground @2xl:col-start-3"
                />
            </Link>
        </li>
    );
}
