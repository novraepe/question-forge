import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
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
import { aiProviders, aiStatuses, aiTasks } from '@/types/ai-assistant';
import type { AiStatus, AiTask } from '@/types/ai-assistant';
import type { Paginated } from '@/types/organization';
import { isMultipleChoice, questionTypes } from '@/types/question';
import type { QuestionType } from '@/types/question';

type Source = {
    id: string;
    name: string;
    question_type: QuestionType;
    version: number;
};

type Props = {
    source: Source | null;
    provider: { provider: string; model: string } | null;
    subjects: { id: string; name: string }[];
    idempotencyKey: string;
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
    usage,
    jobs,
}: Props) {
    const organization = useOrganization();
    const [task, setTask] = useState<AiTask>(source ? 'rewrite' : 'generate');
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
                                        <QuestionField
                                            label="Tipe soal"
                                            error={errors.question_type}
                                        >
                                            {(id) => (
                                                <QuestionSelect
                                                    id={id}
                                                    name="question_type"
                                                >
                                                    {Object.entries(
                                                        questionTypes,
                                                    ).map(([value, name]) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {name}
                                                        </option>
                                                    ))}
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
                                                    defaultValue={1}
                                                    required
                                                />
                                            )}
                                        </QuestionField>
                                    </div>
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
                                    <div className="grid gap-4 sm:grid-cols-3">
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
                                        <QuestionField
                                            label="Level Bloom"
                                            error={errors.bloom_level}
                                        >
                                            {(id) => (
                                                <QuestionSelect
                                                    id={id}
                                                    name="bloom_level"
                                                >
                                                    <option value="">
                                                        Bebas
                                                    </option>
                                                    {[
                                                        'C1',
                                                        'C2',
                                                        'C3',
                                                        'C4',
                                                        'C5',
                                                        'C6',
                                                    ].map((level) => (
                                                        <option key={level}>
                                                            {level}
                                                        </option>
                                                    ))}
                                                </QuestionSelect>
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
                            {(task === 'rewrite' || task === 'generate') && (
                                <QuestionField
                                    label={
                                        task === 'rewrite'
                                            ? 'Kesulitan yang diinginkan'
                                            : 'Kesulitan'
                                    }
                                    error={errors.difficulty}
                                >
                                    {(id) => (
                                        <QuestionSelect
                                            id={id}
                                            name="difficulty"
                                        >
                                            <option value="">
                                                {task === 'rewrite'
                                                    ? 'Pertahankan tingkat sebelumnya'
                                                    : 'Bebas'}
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
                                    (!source && subjects.length === 0)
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
