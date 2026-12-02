import { Form, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Plus, Search } from 'lucide-react';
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
}: Props) {
    const organization = useOrganization();
    const bankRoute = reviewQueue ? reviewIndex : index;
    const form = useForm({
        question_ids: [] as string[],
        action: 'category' as QuestionAction,
        category_id: null as string | null,
        subject_id: null as string | null,
        tag_ids: [] as string[],
    });
    const canExport = organization.canAuthor && !reviewQueue;
    const selectable = questions.data
        .filter((question) => question.canManage || canExport)
        .map((question) => question.id);
    const selected = form.data.question_ids;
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

    function apply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(bulk(organization.id), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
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
            <Form
                action={bankRoute(organization.id)}
                className="space-y-3 rounded-xl border p-4"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-wrap items-end gap-2">
                            <div className="min-w-48 flex-1">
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
                                            placeholder="Nama atau isi soal"
                                        />
                                    )}
                                </QuestionField>
                            </div>
                            <Button variant="outline" disabled={processing}>
                                <Search aria-hidden /> Cari
                            </Button>
                            {Object.keys(filters).length > 0 && (
                                <Button variant="ghost" asChild>
                                    <Link href={bankRoute(organization.id)}>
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

            {canExport && questions.total > 0 && (
                <div className="flex flex-wrap items-start gap-2">
                    <MoodleExportButton
                        selection={{ mode: 'filter', filters }}
                        label="Ekspor hasil filter"
                    />
                    {selected.length > 0 && (
                        <MoodleExportButton
                            selection={{
                                mode: 'selection',
                                question_ids: selected,
                            }}
                            label="Ekspor soal dipilih"
                        />
                    )}
                    {selected.length > 0 && moodleCourses.length > 0 && (
                        <MoodleQuizDialog
                            courses={moodleCourses}
                            questions={questions.data.filter((question) =>
                                selected.includes(question.id),
                            )}
                        />
                    )}
                    {moodleCourses.length > 0 && (
                        <MoodleQuizDialog courses={moodleCourses} />
                    )}
                </div>
            )}

            {selectable.length > 0 && (
                <div className="space-y-3">
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={allSelected}
                            onChange={(event) =>
                                form.setData(
                                    'question_ids',
                                    event.target.checked ? selectable : [],
                                )
                            }
                        />
                        Pilih semua soal di halaman ini
                    </label>
                    {selected.length > 0 && canManageSelection && (
                        <form
                            onSubmit={apply}
                            className="space-y-3 rounded-lg border bg-muted/30 p-4"
                        >
                            <p className="text-sm font-medium">
                                {selected.length} soal dipilih
                            </p>
                            <div className="flex flex-wrap items-end gap-3">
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
                                            {Object.entries(questionActions)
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
                                                    form.data.category_id ?? ''
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'category_id',
                                                        event.target.value ||
                                                            null,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Tanpa kategori
                                                </option>
                                                {categories.map((category) => (
                                                    <option
                                                        key={category.id}
                                                        value={category.id}
                                                    >
                                                        {category.name}
                                                    </option>
                                                ))}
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
                                                    form.data.subject_id ?? ''
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'subject_id',
                                                        event.target.value ||
                                                            null,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Tanpa mata pelajaran
                                                </option>
                                                {subjects.map((subject) => (
                                                    <option
                                                        key={subject.id}
                                                        value={subject.id}
                                                    >
                                                        {subject.name}
                                                    </option>
                                                ))}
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
                                                value={form.data.tag_ids}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'tag_ids',
                                                        Array.from(
                                                            event.target
                                                                .selectedOptions,
                                                            (tag) => tag.value,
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
                                <Button disabled={form.processing}>
                                    Terapkan
                                </Button>
                            </div>
                            <InputError
                                message={form.errors.question_ids}
                                role="alert"
                            />
                        </form>
                    )}
                </div>
            )}

            <p className="text-sm text-muted-foreground">
                {questions.total} soal
            </p>
            {questions.data.length > 0 ? (
                <ul className="divide-y overflow-hidden rounded-xl border">
                    {questions.data.map((question) => (
                        <li
                            key={question.id}
                            className="flex items-start gap-3 px-4 py-3 hover:bg-accent/50"
                        >
                            {(question.canManage || canExport) && (
                                <input
                                    className="mt-1.5"
                                    type="checkbox"
                                    aria-label={'Pilih ' + question.name}
                                    checked={selected.includes(question.id)}
                                    onChange={(event) =>
                                        form.setData(
                                            'question_ids',
                                            event.target.checked
                                                ? [...selected, question.id]
                                                : selected.filter(
                                                      (id) =>
                                                          id !== question.id,
                                                  ),
                                        )
                                    }
                                />
                            )}
                            <Link
                                href={show([organization.id, question.id])}
                                className="flex min-w-0 flex-1 items-start justify-between gap-2 rounded-sm focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <span className="min-w-0 space-y-1">
                                    <span className="block font-medium break-words">
                                        {question.name}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {[
                                            questionTypes[
                                                question.question_type
                                            ],
                                            question.subject,
                                            question.category,
                                            question.author,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                    {question.tags.length > 0 && (
                                        <span className="flex flex-wrap gap-1">
                                            {question.tags.map((tag) => (
                                                <Badge
                                                    key={tag.id}
                                                    variant="outline"
                                                >
                                                    {tag.name}
                                                </Badge>
                                            ))}
                                        </span>
                                    )}
                                </span>
                                <span className="flex items-center gap-2">
                                    <Badge
                                        variant={
                                            question.status === 'approved'
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                    >
                                        {questionStatuses[question.status]}
                                    </Badge>
                                    <ArrowRight
                                        aria-hidden
                                        className="hidden size-4 text-muted-foreground sm:block"
                                    />
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                    {reviewQueue
                        ? 'Belum ada soal dalam antrean review ini.'
                        : 'Tidak ada soal yang cocok.'}
                </p>
            )}
            <Pagination
                records={questions}
                pageHref={(page) =>
                    bankRoute(organization.id, { query: { ...filters, page } })
                }
            />
        </OrganizationPage>
    );
}
