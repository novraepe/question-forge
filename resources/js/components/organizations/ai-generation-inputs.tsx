import { useHttp } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ChangeEvent, Dispatch, SetStateAction } from 'react';
import InputError from '@/components/input-error';
import { useOrganization } from '@/components/organizations/organization-page';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { preview } from '@/routes/organizations/ai/references';

export type AiTopicInput = { id: number; name: string; scope?: string };

export type AiReferenceInput = {
    id: number;
    name: string;
    topicId: number | 'all' | '';
    text: string;
    truncated: boolean;
    warnings: string[];
};

export type AiTopicLimits = {
    maxTopics: number;
    maxReferences: number;
    maxReferenceCharacters: number;
    maxUploadBytes: number;
};

type Errors = Record<string, string | undefined>;

const textareaClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring';

export function AiTopicOptions({ topics }: { topics: AiTopicInput[] }) {
    return topics.map((topic, index) => (
        <option key={topic.id} value={topic.id}>
            {topic.name.trim() || 'Topik ' + (index + 1)}
        </option>
    ));
}

export function AiTopicFields({
    topics,
    maxTopics,
    errors,
    onNameChange,
    onAdd,
    onRemove,
}: {
    topics: AiTopicInput[];
    maxTopics: number;
    errors: Errors;
    onNameChange: (id: number, name: string) => void;
    onAdd: () => void;
    onRemove: (id: number) => void;
}) {
    return (
        <fieldset className="space-y-3 border-t pt-3">
            <legend className="pe-2 font-semibold">
                Topik dan cakupan materi
            </legend>
            <InputError message={errors.topics} />
            {topics.map((topic, index) => {
                const prefix = 'topics[' + index + ']';
                return (
                    <div
                        key={topic.id}
                        className="space-y-3 rounded-lg border p-3"
                    >
                        <input
                            type="hidden"
                            name={prefix + '[id]'}
                            value={topic.id}
                        />
                        <div className="flex items-start gap-2">
                            <div className="min-w-0 flex-1">
                                <QuestionField
                                    label={'Topik ' + (index + 1)}
                                    error={errors['topics.' + index + '.name']}
                                >
                                    {(id) => (
                                        <Input
                                            id={id}
                                            name={prefix + '[name]'}
                                            value={topic.name}
                                            placeholder={
                                                index === 0
                                                    ? 'Contoh: Jaringan komputer'
                                                    : 'Contoh: Keamanan jaringan'
                                            }
                                            onChange={(event) =>
                                                onNameChange(
                                                    topic.id,
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={255}
                                            required
                                        />
                                    )}
                                </QuestionField>
                            </div>
                            {topics.length > 1 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="mt-5"
                                    aria-label={'Hapus topik ' + (index + 1)}
                                    onClick={() => onRemove(topic.id)}
                                >
                                    <Trash2 aria-hidden />
                                </Button>
                            )}
                        </div>
                        <QuestionField
                            label="Cakupan materi"
                            error={errors['topics.' + index + '.scope']}
                        >
                            {(id) => (
                                <textarea
                                    id={id}
                                    name={prefix + '[scope]'}
                                    defaultValue={topic.scope}
                                    rows={2}
                                    maxLength={1500}
                                    className={textareaClass}
                                    placeholder="Contoh: Fungsi router dan perbedaan LAN dengan WAN"
                                />
                            )}
                        </QuestionField>
                    </div>
                );
            })}
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={topics.length >= maxTopics}
                onClick={onAdd}
            >
                <Plus aria-hidden /> Tambah topik
            </Button>
        </fieldset>
    );
}

export function AiReferenceFields({
    topics,
    references,
    setReferences,
    limits,
    errors,
    onBusyChange,
    initialManual = '',
    allowUploads = true,
}: {
    topics: AiTopicInput[];
    references: AiReferenceInput[];
    setReferences: Dispatch<SetStateAction<AiReferenceInput[]>>;
    limits: AiTopicLimits;
    errors: Errors;
    onBusyChange: (busy: boolean) => void;
    initialManual?: string;
    allowUploads?: boolean;
}) {
    const organization = useOrganization();
    const request = useHttp<
        { document: File | null },
        Pick<AiReferenceInput, 'text' | 'truncated' | 'warnings'>
    >(null, { document: null });
    const [manual, setManual] = useState(initialManual);
    const [failure, setFailure] = useState<string>();
    const nextId = useRef(Math.max(0, ...references.map(({ id }) => id)) + 1);
    const characterCount = (value: string) => Array.from(value.trim()).length;

    function update(id: number, patch: Partial<AiReferenceInput>) {
        setReferences((current) =>
            current.map((source) =>
                source.id === id ? { ...source, ...patch } : source,
            ),
        );
    }

    async function upload(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (
            !file ||
            request.processing ||
            references.length >= limits.maxReferences
        ) {
            return;
        }

        request.clearErrors();
        setFailure(undefined);
        if (file.size > limits.maxUploadBytes) {
            setFailure('Ukuran berkas melebihi batas unggahan.');
            return;
        }

        onBusyChange(true);
        request.setData('document', file);
        let validationFailed = false;
        try {
            const result = await request.submit(preview(organization.id), {
                onError: () => {
                    validationFailed = true;
                },
            });
            const id = nextId.current++;
            setReferences((current) => [
                ...current,
                { ...result, id, name: file.name, topicId: 'all' },
            ]);
        } catch {
            if (!validationFailed) {
                setFailure('Berkas gagal dibaca. Coba unggah kembali.');
            }
        } finally {
            request.setData('document', null);
            onBusyChange(false);
        }
    }

    return (
        <fieldset className="space-y-3 border-t pt-3">
            <legend className="pe-2 font-semibold">Referensi materi</legend>
            <QuestionField
                label="Kutipan materi referensi"
                error={errors.reference}
            >
                {(id) => (
                    <textarea
                        id={id}
                        name="reference"
                        value={manual}
                        rows={3}
                        maxLength={3500}
                        onChange={(event) => setManual(event.target.value)}
                        className={textareaClass}
                        placeholder="Tempel kutipan yang berlaku untuk semua topik."
                    />
                )}
            </QuestionField>
            {allowUploads && (
                <>
                    <QuestionField
                        label="Unggah referensi DOCX atau PDF teks"
                        error={request.errors.document ?? failure}
                    >
                        {(id) => (
                            <Input
                                id={id}
                                type="file"
                                accept=".docx,.pdf"
                                onChange={(event) => void upload(event)}
                                disabled={
                                    request.processing ||
                                    references.length >= limits.maxReferences
                                }
                            />
                        )}
                    </QuestionField>
                    <p className="text-sm text-muted-foreground">
                        Maksimal {limits.maxReferences} berkas, masing-masing{' '}
                        {(limits.maxUploadBytes / 1024 / 1024).toLocaleString(
                            'id-ID',
                            {
                                maximumFractionDigits: 2,
                            },
                        )}{' '}
                        MB. Periksa teks sebelum menyetujui pengiriman ke AI.
                    </p>
                    {request.processing && (
                        <p role="status" className="text-sm">
                            Membaca referensi…
                        </p>
                    )}
                    <InputError message={errors.reference_sources} />
                    {references.map((source, index) => (
                        <div
                            key={source.id}
                            className="space-y-3 rounded-lg border p-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <p className="min-w-0 text-sm font-medium break-words">
                                    {source.name}
                                </p>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={'Hapus ' + source.name}
                                    onClick={() =>
                                        setReferences((current) =>
                                            current.filter(
                                                ({ id }) => id !== source.id,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden />
                                </Button>
                            </div>
                            <input
                                type="hidden"
                                name={
                                    'reference_sources[' + index + '][topic_id]'
                                }
                                value={
                                    source.topicId === 'all'
                                        ? ''
                                        : source.topicId
                                }
                            />
                            <QuestionField
                                label="Gunakan untuk"
                                error={
                                    errors[
                                        'reference_sources.' +
                                            index +
                                            '.topic_id'
                                    ]
                                }
                            >
                                {(id) => (
                                    <QuestionSelect
                                        id={id}
                                        value={source.topicId}
                                        required
                                        onChange={(event) => {
                                            const value = event.target.value;
                                            update(source.id, {
                                                topicId:
                                                    value === 'all' ||
                                                    value === ''
                                                        ? value
                                                        : Number(value),
                                            });
                                        }}
                                    >
                                        <option value="" disabled>
                                            Pilih topik
                                        </option>
                                        <option value="all">Semua topik</option>
                                        <AiTopicOptions topics={topics} />
                                    </QuestionSelect>
                                )}
                            </QuestionField>
                            {source.truncated && (
                                <p className="text-sm text-muted-foreground">
                                    Pratinjau dibatasi hingga 40.000 karakter.
                                    Unggah bagian yang diperlukan jika teksnya
                                    belum terlihat.
                                </p>
                            )}
                            {source.warnings.map((warning) => (
                                <p
                                    key={warning}
                                    className="text-sm text-muted-foreground"
                                >
                                    {warning}
                                </p>
                            ))}
                            <AiReferenceExcerpt
                                source={source}
                                index={index}
                                error={
                                    errors[
                                        'reference_sources.' + index + '.text'
                                    ]
                                }
                                onChange={(text) => update(source.id, { text })}
                            />
                        </div>
                    ))}
                    {(manual.trim() !== '' || references.length > 0) && (
                        <ul className="space-y-1 text-sm text-muted-foreground">
                            {topics.map((topic, index) => {
                                const count =
                                    characterCount(manual) +
                                    references.reduce(
                                        (sum, source) =>
                                            sum +
                                            (source.topicId === 'all' ||
                                            source.topicId === topic.id
                                                ? characterCount(source.text)
                                                : 0),
                                        0,
                                    );
                                return (
                                    <li key={topic.id} className="break-words">
                                        {topic.name.trim() ||
                                            'Topik ' + (index + 1)}{' '}
                                        · {count.toLocaleString('id-ID')} /{' '}
                                        {limits.maxReferenceCharacters.toLocaleString(
                                            'id-ID',
                                        )}{' '}
                                        karakter referensi
                                        <InputError
                                            message={
                                                errors[
                                                    'topics.' +
                                                        index +
                                                        '.reference'
                                                ] ??
                                                (count >
                                                limits.maxReferenceCharacters
                                                    ? 'Ringkas kutipan untuk topik ini.'
                                                    : undefined)
                                            }
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </>
            )}
        </fieldset>
    );
}

function AiReferenceExcerpt({
    source,
    index,
    error,
    onChange,
}: {
    source: AiReferenceInput;
    index: number;
    error?: string;
    onChange: (text: string) => void;
}) {
    const area = useRef<HTMLTextAreaElement>(null);

    function useSelection() {
        const input = area.current;
        if (input && input.selectionStart !== input.selectionEnd) {
            onChange(
                input.value.slice(input.selectionStart, input.selectionEnd),
            );
            input.focus();
        }
    }

    return (
        <QuestionField label="Teks yang akan dipakai" error={error}>
            {(id) => (
                <div className="space-y-2">
                    <textarea
                        ref={area}
                        id={id}
                        name={'reference_sources[' + index + '][text]'}
                        value={source.text}
                        onChange={(event) => onChange(event.target.value)}
                        rows={5}
                        required
                        className={textareaClass}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={useSelection}
                    >
                        Pakai teks yang disorot
                    </Button>
                </div>
            )}
        </QuestionField>
    );
}
