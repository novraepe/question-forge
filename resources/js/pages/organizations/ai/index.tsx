import { Form, Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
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
import { Input } from '@/components/ui/input';
import { index, show, store } from '@/routes/organizations/ai';
import { show as showQuestion } from '@/routes/organizations/questions';
import {
    aiCognitiveLevels,
    aiDifficulties,
    aiProviders,
    aiStatuses,
    aiTasks,
} from '@/types/ai-assistant';
import type { AiStatus, AiTask } from '@/types/ai-assistant';
import type { Paginated } from '@/types/organization';
import {
    answerOptionLetter,
    isMultipleChoice,
    questionTypes,
} from '@/types/question';
import type { QuestionType } from '@/types/question';

type Source = {
    id: string;
    name: string;
    question_type: QuestionType;
    version: number;
};

const bloomLevels = ['C1', 'C2', 'C3', 'C4', 'C5', 'C6'] as const;

function AiMarkRules({
    errors,
}: {
    errors: Record<string, string | undefined>;
}) {
    return (
        <fieldset className="space-y-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">Bobot soal</legend>
            <p className="text-sm text-muted-foreground">
                Atur bobot menurut tingkat kesulitan dan level Bloom. Sel kosong
                mengikuti bobot usulan AI.
            </p>
            <InputError message={errors.mark_rules} />
            {Object.entries(aiDifficulties).map(([difficulty, label]) => (
                <fieldset key={difficulty} className="min-w-0 space-y-2">
                    <legend className="text-sm font-medium">{label}</legend>
                    <InputError message={errors[`mark_rules.${difficulty}`]} />
                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-6">
                        {bloomLevels.map((level) => {
                            const error =
                                errors[`mark_rules.${difficulty}.${level}`];

                            return (
                                <QuestionField
                                    key={level}
                                    label={level}
                                    error={error}
                                >
                                    {(id) => (
                                        <Input
                                            id={id}
                                            aria-invalid={Boolean(error)}
                                            name={`mark_rules[${difficulty}][${level}]`}
                                            type="number"
                                            inputMode="decimal"
                                            min="0.00001"
                                            max="99999"
                                            step="0.00001"
                                        />
                                    )}
                                </QuestionField>
                            );
                        })}
                    </div>
                </fieldset>
            ))}
        </fieldset>
    );
}

type Props = {
    source: Source | null;
    provider: { provider: string; model: string } | null;
    subjects: { id: string; name: string }[];
    idempotencyKey: string;
    maxQuestions: number;
    usage: {
        organization: { jobs: number; limit: number };
        user: {
            jobs: number;
            limit: number;
            input_tokens: number;
            output_tokens: number;
        };
    };
    jobs: Paginated<{
        id: string;
        task: AiTask;
        status: AiStatus;
        created_at: string;
    }>;
};

export default function AiAssistantPage(props: Props) {
    return <AssistantForm key={props.source?.id ?? 'generate'} {...props} />;
}

function AssistantForm({
    source,
    provider,
    subjects,
    idempotencyKey,
    maxQuestions,
    usage,
    jobs,
}: Props) {
    const organization = useOrganization();
    const [task, setTask] = useState<AiTask>(source ? 'rewrite' : 'generate');
    const [rows, setRows] = useState<
        { id: number; count: string; questionType: QuestionType | '' }[]
    >([{ id: 0, count: '1', questionType: 'multiple_choice_single' }]);
    const nextRowId = useRef(1);
    const total = rows.reduce((sum, row) => sum + Number(row.count), 0);
    const quotaAvailable =
        usage.user.jobs < usage.user.limit &&
        usage.organization.jobs < usage.organization.limit;
    const allowedTasks = (Object.keys(aiTasks) as AiTask[]).filter(
        (option) =>
            option !== 'generate' &&
            (option !== 'distractors' ||
                (source && isMultipleChoice(source.question_type))),
    );

    return (
        <OrganizationPage
            title="Asisten AI"
            action={
                source && (
                    <Button variant="outline" asChild>
                        <Link href={showQuestion([organization.id, source.id])}>
                            Kembali ke soal
                        </Link>
                    </Button>
                )
            }
        >
            <section className="space-y-2 rounded-xl border p-4 text-sm sm:p-5">
                <p>
                    Permintaan Anda hari ini {usage.user.jobs} /{' '}
                    {usage.user.limit}
                    {' · '}Organisasi {usage.organization.jobs} /{' '}
                    {usage.organization.limit}
                </p>
                <p className="text-muted-foreground">
                    Token Anda hari ini{' '}
                    {usage.user.input_tokens.toLocaleString('id-ID')} masuk
                    {' · '}
                    {usage.user.output_tokens.toLocaleString('id-ID')} keluar
                </p>
                {provider && (
                    <p className="text-muted-foreground">
                        {aiProviders[provider.provider]} · {provider.model}
                    </p>
                )}
            </section>

            {provider ? (
                <Form
                    action={store(organization.id)}
                    className="space-y-4 rounded-xl border p-4 sm:p-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={idempotencyKey}
                            />
                            {source ? (
                                <>
                                    <input
                                        type="hidden"
                                        name="question_id"
                                        value={source.id}
                                    />
                                    <p className="font-medium break-words">
                                        {source.name}{' '}
                                        <span className="text-sm text-muted-foreground">
                                            · Versi {source.version}
                                        </span>
                                    </p>
                                    <InputError message={errors.question_id} />
                                    <QuestionField
                                        label="Tugas AI"
                                        error={errors.task}
                                    >
                                        {(id) => (
                                            <QuestionSelect
                                                id={id}
                                                name="task"
                                                value={task}
                                                onChange={(event) =>
                                                    setTask(
                                                        event.target
                                                            .value as AiTask,
                                                    )
                                                }
                                            >
                                                {allowedTasks.map((option) => (
                                                    <option
                                                        key={option}
                                                        value={option}
                                                    >
                                                        {aiTasks[option]}
                                                    </option>
                                                ))}
                                            </QuestionSelect>
                                        )}
                                    </QuestionField>
                                </>
                            ) : (
                                <>
                                    <input
                                        type="hidden"
                                        name="task"
                                        value="generate"
                                    />
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <QuestionField
                                            label="Mata pelajaran"
                                            error={errors.subject_id}
                                        >
                                            {(id) => (
                                                <QuestionSelect
                                                    id={id}
                                                    name="subject_id"
                                                    defaultValue=""
                                                    required
                                                >
                                                    <option value="" disabled>
                                                        Pilih mata pelajaran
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
                                        <QuestionField
                                            label="Topik"
                                            error={errors.topic}
                                        >
                                            {(id) => (
                                                <Input
                                                    id={id}
                                                    name="topic"
                                                    required
                                                    maxLength={255}
                                                />
                                            )}
                                        </QuestionField>
                                    </div>
                                    <fieldset className="space-y-3">
                                        <legend className="font-semibold">
                                            Komposisi soal
                                        </legend>
                                        {rows.map((row, index) => {
                                            const prefix = `composition[${index}]`;
                                            const rowError = `composition.${index}`;
                                            const hasOptions =
                                                row.questionType !== '' &&
                                                isMultipleChoice(
                                                    row.questionType,
                                                );
                                            const minimumOptions =
                                                row.questionType ===
                                                'multiple_choice_multiple'
                                                    ? 3
                                                    : 2;

                                            return (
                                                <div
                                                    key={row.id}
                                                    className={`grid items-end gap-3 rounded-lg border p-3 sm:grid-cols-2 ${hasOptions ? 'xl:grid-cols-[2fr_1fr_1fr_1.1fr_5rem_auto]' : 'xl:grid-cols-[2fr_1fr_1fr_5rem_auto]'}`}
                                                >
                                                    <QuestionField
                                                        label="Tipe soal"
                                                        error={
                                                            errors[
                                                                `${rowError}.question_type`
                                                            ]
                                                        }
                                                    >
                                                        {(id) => (
                                                            <QuestionSelect
                                                                id={id}
                                                                name={`${prefix}[question_type]`}
                                                                value={
                                                                    row.questionType
                                                                }
                                                                required
                                                                onChange={(
                                                                    event,
                                                                ) => {
                                                                    const questionType =
                                                                        event
                                                                            .target
                                                                            .value as QuestionType;
                                                                    setRows(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            current.map(
                                                                                (
                                                                                    entry,
                                                                                ) =>
                                                                                    entry.id ===
                                                                                    row.id
                                                                                        ? {
                                                                                              ...entry,
                                                                                              questionType,
                                                                                          }
                                                                                        : entry,
                                                                            ),
                                                                    );
                                                                }}
                                                            >
                                                                <option
                                                                    value=""
                                                                    disabled
                                                                >
                                                                    Pilih tipe
                                                                    soal
                                                                </option>
                                                                {Object.entries(
                                                                    questionTypes,
                                                                ).map(
                                                                    ([
                                                                        value,
                                                                        name,
                                                                    ]) => (
                                                                        <option
                                                                            key={
                                                                                value
                                                                            }
                                                                            value={
                                                                                value
                                                                            }
                                                                        >
                                                                            {
                                                                                name
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </QuestionSelect>
                                                        )}
                                                    </QuestionField>
                                                    {(
                                                        [
                                                            [
                                                                'difficulty',
                                                                'Kesulitan',
                                                                aiDifficulties,
                                                                'medium',
                                                            ],
                                                            [
                                                                'cognitive_level',
                                                                'Level kognitif',
                                                                aiCognitiveLevels,
                                                                'lots',
                                                            ],
                                                        ] as const
                                                    ).map(
                                                        ([
                                                            field,
                                                            label,
                                                            options,
                                                            initial,
                                                        ]) => (
                                                            <QuestionField
                                                                key={field}
                                                                label={label}
                                                                error={
                                                                    errors[
                                                                        `${rowError}.${field}`
                                                                    ]
                                                                }
                                                            >
                                                                {(id) => (
                                                                    <QuestionSelect
                                                                        id={id}
                                                                        name={`${prefix}[${field}]`}
                                                                        defaultValue={
                                                                            initial
                                                                        }
                                                                        required
                                                                    >
                                                                        {Object.entries(
                                                                            options,
                                                                        ).map(
                                                                            ([
                                                                                value,
                                                                                name,
                                                                            ]) => (
                                                                                <option
                                                                                    key={
                                                                                        value
                                                                                    }
                                                                                    value={
                                                                                        value
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        name
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </QuestionSelect>
                                                                )}
                                                            </QuestionField>
                                                        ),
                                                    )}
                                                    {hasOptions && (
                                                        <QuestionField
                                                            label="Jumlah opsi"
                                                            error={
                                                                errors[
                                                                    `${rowError}.option_count`
                                                                ]
                                                            }
                                                        >
                                                            {(id) => (
                                                                <QuestionSelect
                                                                    key={
                                                                        row.questionType
                                                                    }
                                                                    id={id}
                                                                    name={`${prefix}[option_count]`}
                                                                    defaultValue=""
                                                                >
                                                                    <option value="">
                                                                        Otomatis
                                                                    </option>
                                                                    {Array.from(
                                                                        {
                                                                            length:
                                                                                13 -
                                                                                minimumOptions,
                                                                        },
                                                                        (
                                                                            _,
                                                                            offset,
                                                                        ) => {
                                                                            const count =
                                                                                minimumOptions +
                                                                                offset;
                                                                            return (
                                                                                <option
                                                                                    key={
                                                                                        count
                                                                                    }
                                                                                    value={
                                                                                        count
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        count
                                                                                    }{' '}
                                                                                    opsi
                                                                                    (A–
                                                                                    {answerOptionLetter(
                                                                                        count -
                                                                                            1,
                                                                                    )}
                                                                                    )
                                                                                </option>
                                                                            );
                                                                        },
                                                                    )}
                                                                </QuestionSelect>
                                                            )}
                                                        </QuestionField>
                                                    )}
                                                    <QuestionField
                                                        label="Jumlah"
                                                        error={
                                                            errors[
                                                                `${rowError}.count`
                                                            ]
                                                        }
                                                    >
                                                        {(id) => (
                                                            <Input
                                                                id={id}
                                                                name={`${prefix}[count]`}
                                                                type="number"
                                                                min={1}
                                                                max={
                                                                    maxQuestions
                                                                }
                                                                required
                                                                value={
                                                                    row.count
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) => {
                                                                    const count =
                                                                        event
                                                                            .target
                                                                            .value;
                                                                    setRows(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            current.map(
                                                                                (
                                                                                    entry,
                                                                                ) =>
                                                                                    entry.id ===
                                                                                    row.id
                                                                                        ? {
                                                                                              ...entry,
                                                                                              count,
                                                                                          }
                                                                                        : entry,
                                                                            ),
                                                                    );
                                                                }}
                                                            />
                                                        )}
                                                    </QuestionField>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="icon"
                                                        disabled={
                                                            rows.length === 1
                                                        }
                                                        aria-label={`Hapus baris ${index + 1}`}
                                                        onClick={() =>
                                                            setRows((current) =>
                                                                current.filter(
                                                                    (entry) =>
                                                                        entry.id !==
                                                                        row.id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <Trash2 aria-hidden />
                                                    </Button>
                                                </div>
                                            );
                                        })}
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={
                                                    total >= maxQuestions ||
                                                    rows.length >= maxQuestions
                                                }
                                                onClick={() => {
                                                    const id =
                                                        nextRowId.current++;
                                                    setRows((current) => [
                                                        ...current,
                                                        {
                                                            id,
                                                            count: '1',
                                                            questionType: '',
                                                        },
                                                    ]);
                                                }}
                                            >
                                                <Plus aria-hidden /> Tambah
                                                baris
                                            </Button>
                                            <output
                                                className={
                                                    total > maxQuestions
                                                        ? 'text-sm text-destructive'
                                                        : 'text-sm text-muted-foreground'
                                                }
                                            >
                                                Total {total} / {maxQuestions}{' '}
                                                soal
                                            </output>
                                        </div>
                                        <InputError
                                            message={
                                                errors.composition ??
                                                (total > maxQuestions
                                                    ? `Jumlah seluruh soal maksimal ${maxQuestions}.`
                                                    : undefined)
                                            }
                                        />
                                    </fieldset>
                                    <AiMarkRules errors={errors} />
                                    <QuestionField
                                        label="Tujuan pembelajaran"
                                        error={errors.objectives}
                                    >
                                        {(id) => (
                                            <Input
                                                id={id}
                                                name="objectives"
                                                maxLength={1500}
                                            />
                                        )}
                                    </QuestionField>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <QuestionField
                                            label="Kelas"
                                            error={errors.grade}
                                        >
                                            {(id) => (
                                                <Input
                                                    id={id}
                                                    name="grade"
                                                    maxLength={80}
                                                />
                                            )}
                                        </QuestionField>
                                        <QuestionField
                                            label="Bahasa"
                                            error={errors.language}
                                        >
                                            {(id) => (
                                                <Input
                                                    id={id}
                                                    name="language"
                                                    defaultValue="Bahasa Indonesia"
                                                    maxLength={50}
                                                />
                                            )}
                                        </QuestionField>
                                    </div>
                                    <QuestionField
                                        label="Kutipan materi referensi"
                                        error={errors.reference}
                                    >
                                        {(id) => (
                                            <textarea
                                                id={id}
                                                name="reference"
                                                rows={3}
                                                maxLength={3500}
                                                className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                            />
                                        )}
                                    </QuestionField>
                                </>
                            )}
                            {task === 'rewrite' && (
                                <QuestionField
                                    label="Kesulitan yang diinginkan"
                                    error={errors.difficulty}
                                >
                                    {(id) => (
                                        <QuestionSelect
                                            id={id}
                                            name="difficulty"
                                        >
                                            <option value="">
                                                Pertahankan tingkat sebelumnya
                                            </option>
                                            <option value="easy">Mudah</option>
                                            <option value="medium">
                                                Sedang
                                            </option>
                                            <option value="hard">Sulit</option>
                                        </QuestionSelect>
                                    )}
                                </QuestionField>
                            )}
                            <QuestionField
                                label="Instruksi tambahan"
                                error={errors.instructions}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        name="instructions"
                                        maxLength={1000}
                                    />
                                )}
                            </QuestionField>
                            <div>
                                <label className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="consent"
                                        value="1"
                                        required
                                        className="mt-1"
                                    />
                                    Saya setuju teks dikirim ke provider yang
                                    tercantum dan sudah memeriksa bahwa teks
                                    bebas dari data pribadi siswa.
                                </label>
                                <InputError message={errors.consent} />
                            </div>
                            <InputError
                                role="alert"
                                message={
                                    errors.ai ??
                                    (!quotaAvailable
                                        ? 'Kuota AI hari ini telah habis.'
                                        : undefined)
                                }
                            />
                            {!source && subjects.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Tambahkan mata pelajaran aktif untuk membuat
                                    soal.
                                </p>
                            )}
                            <Button
                                disabled={
                                    processing ||
                                    !quotaAvailable ||
                                    (!source &&
                                        (subjects.length === 0 ||
                                            total < 1 ||
                                            total > maxQuestions))
                                }
                            >
                                {processing ? 'Mengirim…' : 'Jalankan AI'}
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                    Provider AI belum dikonfigurasi. Hubungi administrator
                    aplikasi.
                </p>
            )}

            <section className="space-y-3">
                <h2 className="font-semibold">Riwayat permintaan</h2>
                {jobs.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada permintaan AI.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {jobs.data.map((job) => (
                            <li key={job.id}>
                                <Link
                                    href={show([organization.id, job.id])}
                                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-muted"
                                >
                                    <span className="text-sm font-medium">
                                        {aiTasks[job.task]}
                                        <span className="ms-2 text-xs text-muted-foreground">
                                            {new Date(
                                                job.created_at,
                                            ).toLocaleString('id-ID')}
                                        </span>
                                    </span>
                                    <Badge variant="outline">
                                        {aiStatuses[job.status]}
                                    </Badge>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination
                    records={jobs}
                    pageHref={(page) =>
                        index(organization.id, {
                            query: { page, question: source?.id },
                        })
                    }
                />
            </section>
        </OrganizationPage>
    );
}
