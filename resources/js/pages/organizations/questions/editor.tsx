import { Link, router, useForm, useHttp } from '@inertiajs/react';
import { ArrowLeft, Eye, Save } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { QuestionAnswers } from '@/components/questions/question-answers';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import { QuestionPreview } from '@/components/questions/question-preview';
import {
    emptyDocument,
    RichTextEditor,
} from '@/components/questions/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show as showAiJob } from '@/routes/organizations/ai';
import {
    preview as previewAiCandidate,
    store as storeAiCandidate,
} from '@/routes/organizations/ai/candidates';
import { show as showImport } from '@/routes/organizations/imports';
import {
    preview as previewImportItem,
    update as updateImportItem,
} from '@/routes/organizations/imports/items';
import {
    index,
    preview,
    previewEdit,
    show,
    store,
    update,
} from '@/routes/organizations/questions';
import { isMultipleChoice, questionTypes } from '@/types/question';
import type {
    QuestionAnswerInput,
    QuestionConfig,
    QuestionDraft,
    QuestionInput,
    QuestionPreview as Preview,
    QuestionType,
} from '@/types/question';

type Option = {
    id: string;
    name: string;
    is_active: boolean;
    parent_id?: string | null;
};

type Props = {
    question: QuestionDraft | null;
    subjects: Option[];
    categories: Option[];
    aiCandidate?: {
        jobId: string;
        index: number;
        warnings: string[];
    };
    importItem?: {
        id: string;
        batchId: string;
        sourceOrder: number;
        evidence: string;
        warnings: string[];
        errors: Record<string, string>;
    };
};

const defaultConfig: QuestionConfig = {
    shuffle_answers: true,
    correct_answer: true,
    case_sensitive: false,
    response_format: 'editor',
    response_required: true,
    response_field_lines: 10,
    attachments: 0,
    grader_info: null,
};

function blankAnswer(fraction: string): QuestionAnswerInput {
    return {
        answer_text: '',
        answer_json: null,
        fraction,
        feedback_json: null,
    };
}

function defaultAnswers(type: QuestionType): QuestionAnswerInput[] {
    switch (type) {
        case 'multiple_choice_single':
        case 'true_false':
            return [blankAnswer('100'), blankAnswer('0')];
        case 'multiple_choice_multiple':
            return [blankAnswer('50'), blankAnswer('50')];
        case 'short_answer':
            return [blankAnswer('100')];
        case 'essay':
        case 'matching':
            return [];
    }
}

function initialInput(question: QuestionDraft | null): QuestionInput {
    if (question) {
        const { id: _id, config, ...values } = question;

        return { ...values, config: { ...defaultConfig, ...config } };
    }

    return {
        name: '',
        question_type: 'multiple_choice_single',
        subject_id: null,
        category_id: null,
        content_json: emptyDocument,
        general_feedback_json: null,
        default_mark: '1',
        penalty: '0',
        difficulty: null,
        bloom_level: null,
        version: null,
        config: defaultConfig,
        answers: defaultAnswers('multiple_choice_single'),
    };
}

export default function QuestionEditor(props: Props) {
    const organization = useOrganization();
    const key = [
        organization.id,
        props.question?.id,
        props.question?.version,
        props.aiCandidate?.index,
    ].join('/');

    return <EditorForm key={key} {...props} />;
}

function EditorForm({
    question,
    subjects,
    categories,
    importItem,
    aiCandidate,
}: Props) {
    const organization = useOrganization();
    const form = useForm<QuestionInput>(
        aiCandidate
            ? `ai-editor:${organization.id}:${aiCandidate.jobId}:${aiCandidate.index}`
            : undefined,
        initialInput(question),
    );
    const guardChanges = Boolean(
        aiCandidate && (form.isDirty || form.processing),
    );

    useEffect(() => {
        if (!guardChanges) {
            return;
        }

        const removeGuard = router.on('before', (event) => {
            if (event.detail.visit.method === 'get') {
                return window.confirm(
                    'Perubahan soal belum disimpan. Tinggalkan editor?',
                );
            }
        });
        const warnBeforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', warnBeforeUnload);

        return () => {
            removeGuard();
            window.removeEventListener('beforeunload', warnBeforeUnload);
        };
    }, [guardChanges]);
    const [answerKeys, setAnswerKeys] = useState(() =>
        form.data.answers.map((_, i) => i),
    );
    const keyCounter = useRef(answerKeys.length);
    const [uploads, setUploads] = useState(0);
    const [previewData, setPreviewData] = useState<Preview | null>(null);
    const [previewFailure, setPreviewFailure] = useState<string>();
    const previewRequest = useHttp<QuestionInput, Preview>(null, form.data);
    const errors = { ...form.errors, ...previewRequest.errors } as Record<
        string,
        string | undefined
    >;
    const busy = form.processing || previewRequest.processing || uploads > 0;
    const data = form.data;
    const importArgs: [string, string, string] | null = importItem
        ? [organization.id, importItem.batchId, importItem.id]
        : null;
    const reviewingCandidate =
        importItem !== undefined || aiCandidate !== undefined;
    let saveAction = question
        ? update([organization.id, question.id])
        : store(organization.id);
    let previewAction = question
        ? previewEdit([organization.id, question.id])
        : preview(organization.id);
    let backAction = index(organization.id);
    let backLabel = 'Bank soal';
    let title = question ? 'Ubah draf soal' : 'Buat soal';

    if (importArgs && importItem) {
        saveAction = updateImportItem(importArgs);
        previewAction = previewImportItem(importArgs);
        backAction = showImport([organization.id, importItem.batchId]);
        backLabel = 'Kembali ke impor';
        title = 'Koreksi soal ' + importItem.sourceOrder;
    }

    if (aiCandidate) {
        const candidateArgs: [string, string, number] = [
            organization.id,
            aiCandidate.jobId,
            aiCandidate.index,
        ];
        saveAction = storeAiCandidate(candidateArgs);
        previewAction = previewAiCandidate(candidateArgs);
        backAction = showAiJob([organization.id, aiCandidate.jobId]);
        backLabel = 'Kembali ke hasil AI';
        title = 'Tinjau kandidat AI';
    }

    function changeType(type: QuestionType) {
        const sameOptions =
            isMultipleChoice(data.question_type) && isMultipleChoice(type);
        let answers = sameOptions
            ? data.answers.map((answer, index) => ({
                  ...answer,
                  fraction:
                      type === 'multiple_choice_single'
                          ? index === 0
                              ? '100'
                              : '0'
                          : index < 2
                            ? '50'
                            : '0',
              }))
            : defaultAnswers(type);
        if (reviewingCandidate && isMultipleChoice(type)) {
            answers = answers.map((answer) => ({ ...answer, fraction: '' }));
        }

        if (!sameOptions) {
            setAnswerKeys(answers.map(() => keyCounter.current++));
        }

        form.setData((current) => ({
            ...current,
            question_type: type,
            answers,
            config: {
                ...current.config,
                matching_pairs:
                    type === 'matching'
                        ? Array.from({ length: 3 }, () => ({
                              left: '',
                              right: '',
                          }))
                        : undefined,
                correct_answer:
                    reviewingCandidate && type === 'true_false'
                        ? null
                        : current.config.correct_answer,
            },
        }));
        form.clearErrors();
        previewRequest.clearErrors();
    }

    function setConfig<K extends keyof QuestionConfig>(
        key: K,
        value: QuestionConfig[K],
    ) {
        form.setData((current) => ({
            ...current,
            config: { ...current.config, [key]: value },
        }));
    }

    function updateAnswer(index: number, patch: Partial<QuestionAnswerInput>) {
        form.setData((current) => ({
            ...current,
            answers: current.answers.map((answer, i) =>
                i === index ? { ...answer, ...patch } : answer,
            ),
        }));
    }

    function selectCorrect(index: number) {
        form.setData((current) => ({
            ...current,
            answers: current.answers.map((answer, i) => ({
                ...answer,
                fraction: i === index ? '100' : '0',
            })),
        }));
    }

    function addAnswer() {
        const key = keyCounter.current++;
        setAnswerKeys((current) => [...current, key]);
        form.setData((current) => ({
            ...current,
            answers: [
                ...current.answers,
                blankAnswer(
                    current.question_type === 'short_answer' ? '100' : '0',
                ),
            ],
        }));
    }

    function removeAnswer(index: number) {
        setAnswerKeys((current) => current.filter((_, i) => i !== index));
        form.setData((current) => ({
            ...current,
            answers: current.answers.filter((_, i) => i !== index),
        }));
    }

    function uploadStatus(active: boolean) {
        setUploads((current) => current + (active ? 1 : -1));
    }

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) {
            return;
        }
        previewRequest.clearErrors();
        setPreviewFailure(undefined);
        form.submit(saveAction, { preserveScroll: true });
    }

    async function showPreview() {
        form.clearErrors();
        setPreviewFailure(undefined);
        previewRequest.transform(() => data);
        let validationFailed = false;

        try {
            setPreviewData(
                await previewRequest.submit(previewAction, {
                    onError: () => {
                        validationFailed = true;
                    },
                }),
            );
        } catch {
            if (!validationFailed) {
                setPreviewFailure('Pratinjau gagal dimuat. Coba lagi.');
            }
        }
    }

    return (
        <OrganizationPage
            title={title}
            action={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={backAction}>
                            <ArrowLeft aria-hidden /> {backLabel}
                        </Link>
                    </Button>
                    {question && !reviewingCandidate && (
                        <Button variant="outline" asChild>
                            <Link href={show([organization.id, question.id])}>
                                Lihat soal
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            {aiCandidate && (
                <section className="space-y-2 rounded-xl border p-4 text-sm">
                    <p>
                        Periksa isi, kunci, dan nilai sebelum menyimpan kandidat
                        sebagai draf baru.
                    </p>
                    {aiCandidate.warnings.length > 0 && (
                        <ul className="list-disc space-y-1 ps-5 break-words text-muted-foreground">
                            {aiCandidate.warnings.map((message) => (
                                <li key={message}>{message}</li>
                            ))}
                        </ul>
                    )}
                </section>
            )}
            {importItem && (
                <details open className="rounded-xl border p-4">
                    <summary className="cursor-pointer font-medium">
                        Kutipan dokumen sumber
                    </summary>
                    <p className="mt-3 text-sm break-words whitespace-pre-wrap">
                        {importItem.evidence}
                    </p>
                    {[
                        ...importItem.warnings,
                        ...Object.values(importItem.errors),
                    ].length > 0 && (
                        <ul className="mt-3 list-disc ps-5 text-sm text-muted-foreground">
                            {[
                                ...new Set([
                                    ...importItem.warnings,
                                    ...Object.values(importItem.errors),
                                ]),
                            ].map((message) => (
                                <li key={message}>{message}</li>
                            ))}
                        </ul>
                    )}
                </details>
            )}
            <form onSubmit={save} className="space-y-5">
                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
                    <div className="min-w-0 space-y-5">
                        <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                            <QuestionField
                                label="Nama soal"
                                error={errors.name}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        maxLength={255}
                                        value={data.name}
                                        onChange={(e) =>
                                            form.setData('name', e.target.value)
                                        }
                                    />
                                )}
                            </QuestionField>
                            <RichTextEditor
                                label="Teks soal"
                                value={data.content_json}
                                onUpload={uploadStatus}
                                error={errors.content_json}
                                onChange={(value) =>
                                    form.setData('content_json', value)
                                }
                            />
                        </section>

                        <QuestionAnswers
                            data={data}
                            errors={errors}
                            keys={answerKeys}
                            setConfig={setConfig}
                            updateAnswer={updateAnswer}
                            selectCorrect={selectCorrect}
                            addAnswer={addAnswer}
                            removeAnswer={removeAnswer}
                            onUpload={uploadStatus}
                        />
                        <InputError role="alert" message={errors.answers} />
                        <section className="rounded-xl border p-4 sm:p-5">
                            <RichTextEditor
                                compact
                                label="Umpan balik umum"
                                value={data.general_feedback_json}
                                onUpload={uploadStatus}
                                error={errors.general_feedback_json}
                                onChange={(value) =>
                                    form.setData('general_feedback_json', value)
                                }
                            />
                        </section>
                    </div>

                    <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                        <h2 className="font-semibold">Pengaturan soal</h2>
                        <QuestionField
                            label="Tipe soal"
                            error={errors.question_type}
                        >
                            {(id) => (
                                <QuestionSelect
                                    id={id}
                                    value={data.question_type}
                                    onChange={(e) =>
                                        changeType(
                                            e.target.value as QuestionType,
                                        )
                                    }
                                >
                                    {Object.entries(questionTypes).map(
                                        ([type, label]) => (
                                            <option key={type} value={type}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </QuestionSelect>
                            )}
                        </QuestionField>
                        <QuestionField
                            label="Mata pelajaran"
                            error={errors.subject_id}
                        >
                            {(id) => (
                                <QuestionSelect
                                    id={id}
                                    value={data.subject_id ?? ''}
                                    onChange={(e) =>
                                        form.setData(
                                            'subject_id',
                                            e.target.value || null,
                                        )
                                    }
                                >
                                    <option value="">Belum dipilih</option>
                                    {subjects.map((subject) => (
                                        <option
                                            key={subject.id}
                                            value={subject.id}
                                        >
                                            {subject.name}
                                            {subject.is_active
                                                ? ''
                                                : ' (nonaktif)'}
                                        </option>
                                    ))}
                                </QuestionSelect>
                            )}
                        </QuestionField>
                        <QuestionField
                            label="Kategori"
                            error={errors.category_id}
                        >
                            {(id) => (
                                <QuestionSelect
                                    id={id}
                                    value={data.category_id ?? ''}
                                    onChange={(e) =>
                                        form.setData(
                                            'category_id',
                                            e.target.value || null,
                                        )
                                    }
                                >
                                    <option value="">Belum dipilih</option>
                                    {categories.map((category) => {
                                        const parent = categories.find(
                                            (candidate) =>
                                                candidate.id ===
                                                category.parent_id,
                                        );

                                        return (
                                            <option
                                                key={category.id}
                                                value={category.id}
                                            >
                                                {parent
                                                    ? parent.name + ' / '
                                                    : ''}
                                                {category.name}
                                                {category.is_active
                                                    ? ''
                                                    : ' (nonaktif)'}
                                            </option>
                                        );
                                    })}
                                </QuestionSelect>
                            )}
                        </QuestionField>
                        <div className="grid grid-cols-2 gap-3">
                            <QuestionField
                                label="Nilai maksimum"
                                error={errors.default_mark}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        type="number"
                                        step="0.00001"
                                        min="0.00001"
                                        max="99999"
                                        value={data.default_mark}
                                        onChange={(e) =>
                                            form.setData(
                                                'default_mark',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </QuestionField>
                            <QuestionField
                                label="Penalti (0–1)"
                                error={errors.penalty}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        type="number"
                                        step="0.00001"
                                        min="0"
                                        max="1"
                                        value={data.penalty}
                                        onChange={(e) =>
                                            form.setData(
                                                'penalty',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </QuestionField>
                        </div>
                        <QuestionField
                            label="Kesulitan"
                            error={errors.difficulty}
                        >
                            {(id) => (
                                <QuestionSelect
                                    id={id}
                                    value={data.difficulty ?? ''}
                                    onChange={(e) =>
                                        form.setData(
                                            'difficulty',
                                            e.target.value || null,
                                        )
                                    }
                                >
                                    <option value="">Belum diatur</option>
                                    <option value="easy">Mudah</option>
                                    <option value="medium">Sedang</option>
                                    <option value="hard">Sulit</option>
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
                                    value={data.bloom_level ?? ''}
                                    onChange={(e) =>
                                        form.setData(
                                            'bloom_level',
                                            e.target.value || null,
                                        )
                                    }
                                >
                                    <option value="">Belum diatur</option>
                                    {['C1', 'C2', 'C3', 'C4', 'C5', 'C6'].map(
                                        (level) => (
                                            <option key={level} value={level}>
                                                {level}
                                            </option>
                                        ),
                                    )}
                                </QuestionSelect>
                            )}
                        </QuestionField>
                    </section>
                </div>
                <div className="flex flex-wrap items-center justify-end gap-2 border-t pt-4">
                    <div className="mr-auto space-y-1">
                        <InputError
                            role="alert"
                            message={
                                errors.version ?? errors.media ?? previewFailure
                            }
                        />
                        {Object.keys(errors).length > 0 && (
                            <p
                                role="status"
                                className="text-sm text-muted-foreground"
                            >
                                Periksa kolom yang perlu diperbaiki.
                            </p>
                        )}
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={() => {
                            void showPreview();
                        }}
                    >
                        <Eye aria-hidden />{' '}
                        {previewRequest.processing ? 'Memuat…' : 'Pratinjau'}
                    </Button>
                    <Button type="submit" disabled={busy}>
                        <Save aria-hidden />{' '}
                        {form.processing
                            ? 'Menyimpan…'
                            : importItem
                              ? 'Simpan koreksi'
                              : 'Simpan draf'}
                    </Button>
                </div>
            </form>
            <QuestionPreview
                preview={previewData}
                onClose={() => setPreviewData(null)}
            />
        </OrganizationPage>
    );
}
