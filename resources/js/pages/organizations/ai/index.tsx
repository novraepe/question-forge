import { Form, Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import {
    AiReferenceFields,
    AiTopicFields,
    AiTopicOptions,
} from '@/components/organizations/ai-generation-inputs';
import type {
    AiReferenceInput,
    AiTopicInput,
    AiTopicLimits,
} from '@/components/organizations/ai-generation-inputs';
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { duplicate, index, show, store } from '@/routes/organizations/ai';
import { show as showQuestion } from '@/routes/organizations/questions';
import {
    aiCognitiveLevels,
    aiModelChoiceValue,
    aiDifficulties,
    aiProviders,
    aiStatuses,
    aiTasks,
} from '@/types/ai-assistant';
import type { AiModelChoice, AiStatus, AiTask } from '@/types/ai-assistant';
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

type MarkRules = Record<string, Record<string, string>>;

type MarkDefaults = {
    total: number;
    weights: Record<string, Record<string, number>>;
};

function AiMarkRules({
    errors,
    initial,
    defaults,
}: {
    errors: Record<string, string | undefined>;
    initial: MarkRules;
    defaults: MarkDefaults;
}) {
    const [customCount, setCustomCount] = useState(
        () =>
            Object.values(initial).flatMap((row) => Object.values(row)).length,
    );
    const hasErrors = Object.keys(errors).some(
        (field) => field === 'mark_rules' || field.startsWith('mark_rules.'),
    );

    return (
        <details
            className="rounded-md border p-3"
            open={hasErrors || undefined}
            onInvalidCapture={(event) => {
                event.currentTarget.open = true;
            }}
            onChange={(event) => {
                setCustomCount(
                    Array.from(
                        event.currentTarget.querySelectorAll('input'),
                    ).filter((input) => input.value !== '').length,
                );
            }}
        >
            <summary className="cursor-pointer rounded-sm text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring">
                Bobot soal
                <span className="ms-2 font-normal text-muted-foreground">
                    {customCount > 0
                        ? `Total ${defaults.total} poin · ${customCount} bobot khusus`
                        : `Total ${defaults.total} poin`}
                </span>
            </summary>
            <div className="mt-3 space-y-3">
                <p className="text-sm text-muted-foreground">
                    Atur bobot relatif menurut tingkat kesulitan dan level
                    Bloom. Sel kosong memakai angka bawaan yang ditampilkan.
                    Setelah semua soal valid, poin dibagi sesuai perbandingan
                    bobot hingga totalnya {defaults.total}.
                </p>
                <InputError message={errors.mark_rules} />
                {Object.entries(aiDifficulties).map(([difficulty, label]) => (
                    <fieldset key={difficulty} className="min-w-0 space-y-2">
                        <legend className="text-sm font-medium">{label}</legend>
                        <InputError
                            message={errors[`mark_rules.${difficulty}`]}
                        />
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
                                                defaultValue={
                                                    initial[difficulty]?.[level]
                                                }
                                                type="number"
                                                placeholder={String(
                                                    defaults.weights[
                                                        difficulty
                                                    ][level],
                                                )}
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
            </div>
        </details>
    );
}

type GenerationCopy = {
    id: string;
    subject_id: string;
    topics: AiTopicInput[];
    composition: {
        topic_id: number;
        question_type: QuestionType;
        difficulty: string;
        cognitive_level: string;
        option_count?: number;
        count: number;
    }[];
    mark_rules: MarkRules;
    reference_sources: { topic_id: number | null; text: string }[];
    context: Partial<
        Record<
            | 'topic'
            | 'question_type'
            | 'difficulty'
            | 'bloom_level'
            | 'grade'
            | 'objectives'
            | 'reference'
            | 'instructions'
            | 'language',
            string
        >
    > & { count?: number };
    connection_id: string;
    provider: string;
    model: string;
};

type HistoryJob = {
    id: string;
    task: AiTask;
    status: AiStatus;
    created_at: string;
    provider: string;
    model: string;
    duplicate_model: string | null;
    duplicate_key: string;
};

function GenerateAgain({
    job,
    options,
}: {
    job: HistoryJob;
    options: AiModelChoice[];
}) {
    const organization = useOrganization();
    const original = options.find(
        ({ connection_id, model, provider }) =>
            connection_id === job.duplicate_model &&
            model === job.model &&
            provider === job.provider,
    );
    const [selection, setSelection] = useState(
        original
            ? aiModelChoiceValue(original.connection_id, original.model)
            : '',
    );
    const choice = options.find(
        ({ connection_id, model }) =>
            aiModelChoiceValue(connection_id, model) === selection,
    );

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    Generate ulang
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Generate ulang soal</DialogTitle>
                    <DialogDescription>
                        Permintaan baru akan memakai pengaturan dan referensi
                        dari riwayat ini.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={duplicate([organization.id, job.id])}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <QuestionField
                                label="Model AI"
                                error={
                                    errors.ai_model ?? errors.ai_connection_id
                                }
                            >
                                {(id) => (
                                    <QuestionSelect
                                        id={id}
                                        value={selection}
                                        onChange={(event) =>
                                            setSelection(event.target.value)
                                        }
                                        required
                                    >
                                        <option value="">Pilih model AI</option>
                                        {options.map((option) => {
                                            const value = aiModelChoiceValue(
                                                option.connection_id,
                                                option.model,
                                            );
                                            return (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {option.name} ·{' '}
                                                    {option.model}
                                                </option>
                                            );
                                        })}
                                    </QuestionSelect>
                                )}
                            </QuestionField>
                            <input
                                type="hidden"
                                name="ai_connection_id"
                                value={choice?.connection_id ?? ''}
                            />
                            <input
                                type="hidden"
                                name="ai_model"
                                value={choice?.model ?? ''}
                            />
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={job.duplicate_key}
                            />
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    className="mt-1"
                                    type="checkbox"
                                    name="consent"
                                    value="1"
                                    required
                                />
                                Saya setuju mengirim teks dan referensi ke
                                provider yang dipilih.
                            </label>
                            <InputError
                                message={errors.ai ?? errors.consent}
                                role="alert"
                            />
                            <Button disabled={!choice || processing}>
                                {processing ? 'Mengirim…' : 'Generate ulang'}
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

type Props = {
    source: Source | null;
    duplicateInput: GenerationCopy | null;
    provider: AiModelChoice | null;
    modelOptions: AiModelChoice[];
    subjects: { id: string; name: string }[];
    idempotencyKey: string;
    maxQuestions: number;
    markDefaults: MarkDefaults;
    topicLimits: AiTopicLimits;
    usage: {
        organization: { jobs: number; limit: number };
        user: {
            jobs: number;
            limit: number;
            input_tokens: number;
            output_tokens: number;
        };
    };
    jobs: Paginated<HistoryJob>;
};

export default function AiAssistantPage(props: Props) {
    return (
        <AssistantForm
            key={props.duplicateInput?.id ?? props.source?.id ?? 'generate'}
            {...props}
        />
    );
}

function AssistantForm({
    source,
    duplicateInput,
    provider,
    modelOptions,
    subjects,
    idempotencyKey,
    maxQuestions,
    markDefaults,
    topicLimits,
    usage,
    jobs,
}: Props) {
    const organization = useOrganization();
    const initialModel = duplicateInput
        ? modelOptions.find(
              ({ connection_id, model, provider: kind }) =>
                  connection_id === duplicateInput.connection_id &&
                  model === duplicateInput.model &&
                  kind === duplicateInput.provider,
          )
        : provider;
    const [modelValue, setModelValue] = useState(
        initialModel
            ? aiModelChoiceValue(initialModel.connection_id, initialModel.model)
            : '',
    );
    const legacy =
        duplicateInput !== null && duplicateInput.composition.length === 0;
    const initial = duplicateInput?.context;
    const selectedModel = source
        ? provider
        : modelOptions.find(
              (model) =>
                  aiModelChoiceValue(model.connection_id, model.model) ===
                  modelValue,
          );
    const canRun = source
        ? provider !== null
        : modelOptions.length > 0 || duplicateInput !== null;
    const [task, setTask] = useState<AiTask>(source ? 'rewrite' : 'generate');
    const [topics, setTopics] = useState<AiTopicInput[]>(
        duplicateInput?.topics ?? [{ id: 1, name: '' }],
    );
    const [references, setReferences] = useState<AiReferenceInput[]>(() =>
        (duplicateInput?.reference_sources ?? []).map((reference, index) => ({
            id: index + 1,
            name: `Referensi dari riwayat ${index + 1}`,
            text: reference.text,
            topicId: reference.topic_id ?? 'all',
            truncated: false,
            warnings: [],
        })),
    );
    const [readingReference, setReadingReference] = useState(false);
    const [rows, setRows] = useState<
        {
            id: number;
            count: string;
            questionType: QuestionType | '';
            topicId: number | '';
            difficulty?: string;
            cognitiveLevel?: string;
            optionCount?: number;
        }[]
    >(
        () =>
            duplicateInput?.composition.map((row, id) => ({
                id,
                count: String(row.count),
                questionType: row.question_type,
                topicId: row.topic_id,
                difficulty: row.difficulty,
                cognitiveLevel: row.cognitive_level,
                optionCount: row.option_count,
            })) ?? [
                {
                    id: 0,
                    count: '1',
                    questionType: 'multiple_choice_single',
                    topicId: 1,
                },
            ],
    );
    const nextRowId = useRef(rows.length);
    const nextTopicId = useRef(Math.max(0, ...topics.map(({ id }) => id)) + 1);
    const total = legacy
        ? (initial?.count ?? 1)
        : rows.reduce((sum, row) => sum + Number(row.count), 0);
    const quotaAvailable =
        usage.user.jobs < usage.user.limit &&
        usage.organization.jobs < usage.organization.limit;
    const allowedTasks = (Object.keys(aiTasks) as AiTask[]).filter(
        (option) =>
            option !== 'generate' &&
            (option !== 'distractors' ||
                (source && isMultipleChoice(source.question_type))),
    );

    function removeTopic(id: number) {
        setTopics((current) => current.filter((topic) => topic.id !== id));
        setRows((current) =>
            current.map((row) =>
                row.topicId === id ? { ...row, topicId: '' } : row,
            ),
        );
        setReferences((current) =>
            current.map((reference) =>
                reference.topicId === id
                    ? { ...reference, topicId: '' }
                    : reference,
            ),
        );
    }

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
                {selectedModel && (
                    <p className="break-words text-muted-foreground">
                        {selectedModel.name} ·{' '}
                        {aiProviders[selectedModel.provider]} ·{' '}
                        {selectedModel.model}
                    </p>
                )}
            </section>

            {canRun ? (
                <Form
                    action={store(organization.id)}
                    onBefore={() => !readingReference}
                    className="space-y-4 rounded-xl border p-4 sm:p-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={idempotencyKey}
                            />
                            {!source && (
                                <QuestionField
                                    label="Model AI"
                                    error={
                                        errors.ai_model ??
                                        errors.ai_connection_id
                                    }
                                >
                                    {(id) => (
                                        <>
                                            <QuestionSelect
                                                id={id}
                                                value={
                                                    selectedModel
                                                        ? modelValue
                                                        : ''
                                                }
                                                required
                                                onChange={(event) =>
                                                    setModelValue(
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="" disabled>
                                                    Pilih model AI
                                                </option>
                                                {modelOptions.map((model) => {
                                                    const value =
                                                        aiModelChoiceValue(
                                                            model.connection_id,
                                                            model.model,
                                                        );
                                                    return (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {model.name} ·{' '}
                                                            {model.model}
                                                        </option>
                                                    );
                                                })}
                                            </QuestionSelect>
                                            <input
                                                type="hidden"
                                                name="ai_connection_id"
                                                value={
                                                    selectedModel?.connection_id ??
                                                    ''
                                                }
                                            />
                                            <input
                                                type="hidden"
                                                name="ai_model"
                                                value={
                                                    selectedModel?.model ?? ''
                                                }
                                            />
                                        </>
                                    )}
                                </QuestionField>
                            )}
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
                                    <QuestionField
                                        label="Mata pelajaran"
                                        error={errors.subject_id}
                                    >
                                        {(id) => (
                                            <QuestionSelect
                                                id={id}
                                                name="subject_id"
                                                defaultValue={
                                                    subjects.some(
                                                        ({ id }) =>
                                                            id ===
                                                            duplicateInput?.subject_id,
                                                    )
                                                        ? duplicateInput?.subject_id
                                                        : ''
                                                }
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
                                    {legacy ? (
                                        <QuestionField
                                            label="Topik"
                                            error={errors.topic}
                                        >
                                            {(id) => (
                                                <Input
                                                    id={id}
                                                    name="topic"
                                                    defaultValue={
                                                        initial?.topic
                                                    }
                                                    maxLength={255}
                                                    required
                                                />
                                            )}
                                        </QuestionField>
                                    ) : (
                                        <AiTopicFields
                                            topics={topics}
                                            maxTopics={topicLimits.maxTopics}
                                            errors={errors}
                                            onNameChange={(id, name) =>
                                                setTopics((current) =>
                                                    current.map((topic) =>
                                                        topic.id === id
                                                            ? { ...topic, name }
                                                            : topic,
                                                    ),
                                                )
                                            }
                                            onAdd={() => {
                                                const id =
                                                    nextTopicId.current++;
                                                setTopics((current) => [
                                                    ...current,
                                                    { id, name: '' },
                                                ]);
                                            }}
                                            onRemove={removeTopic}
                                        />
                                    )}
                                    <QuestionField
                                        label="Tujuan pembelajaran"
                                        error={errors.objectives}
                                    >
                                        {(id) => (
                                            <Input
                                                id={id}
                                                name="objectives"
                                                defaultValue={
                                                    initial?.objectives
                                                }
                                                placeholder="Contoh: Menjelaskan fungsi router"
                                                maxLength={1500}
                                            />
                                        )}
                                    </QuestionField>
                                    <AiReferenceFields
                                        topics={topics}
                                        references={references}
                                        setReferences={setReferences}
                                        limits={topicLimits}
                                        errors={errors}
                                        onBusyChange={setReadingReference}
                                        initialManual={initial?.reference}
                                        allowUploads={!legacy}
                                    />
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <QuestionField
                                            label="Kelas"
                                            error={errors.grade}
                                        >
                                            {(id) => (
                                                <Input
                                                    id={id}
                                                    name="grade"
                                                    defaultValue={
                                                        initial?.grade
                                                    }
                                                    placeholder="Contoh: XI SMK"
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
                                                    placeholder="Contoh: Bahasa Inggris"
                                                    defaultValue={
                                                        initial?.language ??
                                                        'Bahasa Indonesia'
                                                    }
                                                    maxLength={50}
                                                />
                                            )}
                                        </QuestionField>
                                    </div>
                                    {legacy ? (
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <QuestionField
                                                label="Tipe soal"
                                                error={errors.question_type}
                                            >
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        name="question_type"
                                                        defaultValue={
                                                            initial?.question_type
                                                        }
                                                        required
                                                    >
                                                        {Object.entries(
                                                            questionTypes,
                                                        )
                                                            .filter(
                                                                ([type]) =>
                                                                    type !==
                                                                    'matching',
                                                            )
                                                            .map(
                                                                ([
                                                                    type,
                                                                    label,
                                                                ]) => (
                                                                    <option
                                                                        key={
                                                                            type
                                                                        }
                                                                        value={
                                                                            type
                                                                        }
                                                                    >
                                                                        {label}
                                                                    </option>
                                                                ),
                                                            )}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                            <QuestionField
                                                label="Jumlah soal"
                                                error={errors.count}
                                            >
                                                {(id) => (
                                                    <Input
                                                        id={id}
                                                        name="count"
                                                        type="number"
                                                        min={1}
                                                        max={5}
                                                        defaultValue={
                                                            initial?.count
                                                        }
                                                        required
                                                    />
                                                )}
                                            </QuestionField>
                                            <QuestionField
                                                label="Kesulitan"
                                                error={errors.difficulty}
                                            >
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        name="difficulty"
                                                        defaultValue={
                                                            initial?.difficulty ??
                                                            ''
                                                        }
                                                    >
                                                        <option value="">
                                                            Ditentukan AI
                                                        </option>
                                                        {Object.entries(
                                                            aiDifficulties,
                                                        ).map(
                                                            ([
                                                                value,
                                                                label,
                                                            ]) => (
                                                                <option
                                                                    key={value}
                                                                    value={
                                                                        value
                                                                    }
                                                                >
                                                                    {label}
                                                                </option>
                                                            ),
                                                        )}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                            <QuestionField
                                                label="Taksonomi Bloom"
                                                error={errors.bloom_level}
                                            >
                                                {(id) => (
                                                    <QuestionSelect
                                                        id={id}
                                                        name="bloom_level"
                                                        defaultValue={
                                                            initial?.bloom_level ??
                                                            ''
                                                        }
                                                    >
                                                        <option value="">
                                                            Ditentukan AI
                                                        </option>
                                                        {bloomLevels.map(
                                                            (level) => (
                                                                <option
                                                                    key={level}
                                                                >
                                                                    {level}
                                                                </option>
                                                            ),
                                                        )}
                                                    </QuestionSelect>
                                                )}
                                            </QuestionField>
                                        </div>
                                    ) : (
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
                                                        <div className="sm:col-span-full">
                                                            <QuestionField
                                                                label={
                                                                    'Topik komposisi ' +
                                                                    (index + 1)
                                                                }
                                                                error={
                                                                    errors[
                                                                        rowError +
                                                                            '.topic_id'
                                                                    ]
                                                                }
                                                            >
                                                                {(id) => (
                                                                    <QuestionSelect
                                                                        id={id}
                                                                        name={
                                                                            prefix +
                                                                            '[topic_id]'
                                                                        }
                                                                        value={
                                                                            row.topicId
                                                                        }
                                                                        required
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            const topicId =
                                                                                Number(
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                );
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
                                                                                                      topicId,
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
                                                                            Pilih
                                                                            topik
                                                                        </option>
                                                                        <AiTopicOptions
                                                                            topics={
                                                                                topics
                                                                            }
                                                                        />
                                                                    </QuestionSelect>
                                                                )}
                                                            </QuestionField>
                                                        </div>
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
                                                                        Pilih
                                                                        tipe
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
                                                                    row.difficulty ??
                                                                        'medium',
                                                                ],
                                                                [
                                                                    'cognitive_level',
                                                                    'Level kognitif',
                                                                    aiCognitiveLevels,
                                                                    row.cognitiveLevel ??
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
                                                                    label={
                                                                        label
                                                                    }
                                                                    error={
                                                                        errors[
                                                                            `${rowError}.${field}`
                                                                        ]
                                                                    }
                                                                >
                                                                    {(id) => (
                                                                        <QuestionSelect
                                                                            id={
                                                                                id
                                                                            }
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
                                                                        defaultValue={
                                                                            row.optionCount ??
                                                                            ''
                                                                        }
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
                                                                    placeholder="5"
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
                                                                rows.length ===
                                                                1
                                                            }
                                                            aria-label={`Hapus baris ${index + 1}`}
                                                            onClick={() =>
                                                                setRows(
                                                                    (current) =>
                                                                        current.filter(
                                                                            (
                                                                                entry,
                                                                            ) =>
                                                                                entry.id !==
                                                                                row.id,
                                                                        ),
                                                                )
                                                            }
                                                        >
                                                            <Trash2
                                                                aria-hidden
                                                            />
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
                                                        rows.length >=
                                                            maxQuestions
                                                    }
                                                    onClick={() => {
                                                        const id =
                                                            nextRowId.current++;
                                                        const topicId =
                                                            topics.find(
                                                                (topic) =>
                                                                    !rows.some(
                                                                        (row) =>
                                                                            row.topicId ===
                                                                            topic.id,
                                                                    ),
                                                            )?.id ??
                                                            topics[0].id;
                                                        setRows((current) => [
                                                            ...current,
                                                            {
                                                                id,
                                                                count: '1',
                                                                questionType:
                                                                    '',
                                                                topicId,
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
                                                    Total {total} /{' '}
                                                    {maxQuestions} soal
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
                                    )}
                                    <AiMarkRules
                                        errors={errors}
                                        defaults={markDefaults}
                                        initial={
                                            duplicateInput?.mark_rules ?? {}
                                        }
                                    />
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
                                        defaultValue={initial?.instructions}
                                        placeholder="Contoh: Gunakan situasi sehari-hari"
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
                                    readingReference ||
                                    !selectedModel ||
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
                            <li
                                key={job.id}
                                className="flex flex-wrap items-center justify-between gap-2 p-2"
                            >
                                <Link
                                    href={show([organization.id, job.id])}
                                    className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-2 rounded-md px-2 py-2 hover:bg-muted"
                                >
                                    <span className="text-sm font-medium">
                                        {aiTasks[job.task]}
                                        <span className="ms-2 text-xs text-muted-foreground">
                                            {new Date(
                                                job.created_at,
                                            ).toLocaleString('id-ID')}
                                        </span>
                                        {job.task === 'generate' && (
                                            <span className="block text-xs font-normal break-words text-muted-foreground">
                                                {job.model}
                                            </span>
                                        )}
                                    </span>
                                    <Badge variant="outline">
                                        {job.task === 'generate' &&
                                        job.status === 'completed_with_warnings'
                                            ? 'Perlu perbaikan'
                                            : aiStatuses[job.status]}
                                    </Badge>
                                </Link>
                                {job.duplicate_model !== null && (
                                    <div className="flex flex-wrap gap-2">
                                        {modelOptions.length > 0 && (
                                            <GenerateAgain
                                                job={job}
                                                options={modelOptions}
                                            />
                                        )}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={index(organization.id, {
                                                    query: {
                                                        duplicate: job.id,
                                                    },
                                                })}
                                            >
                                                Duplikasi ke formulir
                                            </Link>
                                        </Button>
                                    </div>
                                )}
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
