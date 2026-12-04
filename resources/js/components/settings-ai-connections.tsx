import { useForm, useHttp } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    discover,
    probe,
    store,
    update,
    defaultMethod as setDefault,
} from '@/routes/ai-settings/connections';
import { aiProviders, aiModelChoiceValue } from '@/types/ai-assistant';
import type { AiModelChoice } from '@/types/ai-assistant';

type Credentials = {
    connection_id: string | null;
    provider: string;
    base_url: string;
    api_key: string;
};

type Connection = {
    id: string;
    name: string;
    provider: string;
    base_url: string | null;
    has_key: boolean;
    models: string[];
    active: boolean;
};

type ProviderModel = { id: string; label: string };

type Diagnostics =
    | { ok: false; message: string }
    | { ok: true; models: ProviderModel[]; next_cursor: string | null }
    | { ok: true; latency_ms: number };

export type AiCatalog = {
    connections: Connection[];
    options: AiModelChoice[];
    default: AiModelChoice | null;
};

export function AiConnections({ catalog }: { catalog: AiCatalog }) {
    const [editing, setEditing] = useState<string | null>(null);
    const choices = catalog.options.filter(
        (option) => option.connection_id !== 'legacy',
    );
    const defaultForm = useForm({
        connection_id:
            catalog.default?.connection_id === 'legacy'
                ? ''
                : (catalog.default?.connection_id ?? ''),
        model:
            catalog.default?.connection_id === 'legacy'
                ? ''
                : (catalog.default?.model ?? ''),
    });
    const defaultValue = defaultForm.data.connection_id
        ? aiModelChoiceValue(
              defaultForm.data.connection_id,
              defaultForm.data.model,
          )
        : '';

    return (
        <section className="space-y-4 rounded-xl border p-4 sm:p-5">
            <div>
                <h2 className="font-semibold">Koneksi dan model Asisten AI</h2>
                <p className="text-sm text-muted-foreground">
                    Model pada koneksi aktif tersedia untuk guru saat membuat
                    soal.
                </p>
            </div>
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    defaultForm.submit(setDefault(), { preserveScroll: true });
                }}
            >
                <div className="min-w-0 flex-1">
                    <QuestionField
                        label="Model default"
                        error={
                            defaultForm.errors.model ??
                            defaultForm.errors.connection_id
                        }
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                value={defaultValue}
                                onChange={(event) => {
                                    const choice = choices.find(
                                        (option) =>
                                            aiModelChoiceValue(
                                                option.connection_id,
                                                option.model,
                                            ) === event.target.value,
                                    );
                                    defaultForm.setData({
                                        connection_id:
                                            choice?.connection_id ?? '',
                                        model: choice?.model ?? '',
                                    });
                                }}
                            >
                                <option value="">Gunakan koneksi bawaan</option>
                                {choices.map((choice) => {
                                    const value = aiModelChoiceValue(
                                        choice.connection_id,
                                        choice.model,
                                    );
                                    return (
                                        <option key={value} value={value}>
                                            {choice.name} · {choice.model}
                                        </option>
                                    );
                                })}
                            </QuestionSelect>
                        )}
                    </QuestionField>
                </div>
                <Button
                    variant="outline"
                    disabled={defaultForm.processing || !defaultForm.isDirty}
                >
                    Simpan default
                </Button>
            </form>
            {catalog.connections.map((connection) => (
                <div key={connection.id} className="space-y-3 border-t pt-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="break-words">
                            <h3 className="font-medium">{connection.name}</h3>
                            <p className="text-sm text-muted-foreground">
                                {aiProviders[connection.provider]} ·{' '}
                                {connection.active ? 'Aktif' : 'Nonaktif'} ·{' '}
                                {connection.models.length} model
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                setEditing(
                                    editing === connection.id
                                        ? null
                                        : connection.id,
                                )
                            }
                        >
                            {editing === connection.id
                                ? 'Tutup'
                                : 'Ubah koneksi'}
                        </Button>
                    </div>
                    {editing === connection.id && (
                        <ConnectionEditor
                            connection={connection}
                            onSaved={() => setEditing(null)}
                        />
                    )}
                </div>
            ))}
            {editing === 'new' ? (
                <div className="space-y-3 border-t pt-3">
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="font-medium">Koneksi baru</h3>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setEditing(null)}
                        >
                            Batal
                        </Button>
                    </div>
                    <ConnectionEditor onSaved={() => setEditing(null)} />
                </div>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setEditing('new')}
                >
                    <Plus aria-hidden /> Tambah koneksi
                </Button>
            )}
        </section>
    );
}

function ConnectionEditor({
    connection,
    onSaved,
}: {
    connection?: Connection;
    onSaved: () => void;
}) {
    const form = useForm({
        name: connection?.name ?? '',
        provider: connection?.provider ?? 'openai',
        base_url: connection?.base_url ?? '',
        api_key: '',
        active: connection?.active ?? true,
        models: connection?.models ?? [],
    });
    const [model, setModel] = useState(connection?.models[0] ?? '');
    const [revision, setRevision] = useState(0);
    const [busy, setBusy] = useState(false);
    const [modelError, setModelError] = useState<string>();

    function changeCredential(
        field: 'provider' | 'base_url' | 'api_key',
        value: string,
    ) {
        if (field === 'api_key') {
            form.setData(field, value);
        } else {
            form.setData((current) => ({
                ...current,
                [field]: value,
                api_key: '',
            }));
        }
        setRevision((current) => current + 1);
    }

    function addModel() {
        const id = model.trim();
        if (!id || id.length > 255 || /[\s\p{Cc}]/u.test(id)) {
            setModelError('Masukkan ID model tanpa spasi.');
            return;
        }
        setModelError(undefined);
        if (!form.data.models.includes(id)) {
            form.setData('models', [...form.data.models, id]);
        }
    }

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy || form.processing) {
            return;
        }
        form.submit(connection ? update(connection.id) : store(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('api_key');
                onSaved();
            },
            onError: () => {
                form.reset('api_key');
                setRevision((current) => current + 1);
            },
        });
    }

    return (
        <form onSubmit={save} className="space-y-4">
            <fieldset disabled={form.processing} className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-2">
                    <QuestionField
                        label="Nama koneksi"
                        error={form.errors.name}
                    >
                        {(id) => (
                            <Input
                                id={id}
                                value={form.data.name}
                                maxLength={120}
                                required
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                            />
                        )}
                    </QuestionField>
                    <QuestionField
                        label="Provider"
                        error={form.errors.provider}
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                value={form.data.provider}
                                disabled={busy}
                                onChange={(event) =>
                                    changeCredential(
                                        'provider',
                                        event.target.value,
                                    )
                                }
                            >
                                {Object.entries(aiProviders).map(
                                    ([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </QuestionSelect>
                        )}
                    </QuestionField>
                </div>
                {form.data.provider === 'openai_compatible' && (
                    <QuestionField
                        label="URL dasar"
                        error={form.errors.base_url}
                    >
                        {(id) => (
                            <Input
                                id={id}
                                value={form.data.base_url}
                                type="url"
                                maxLength={2048}
                                required
                                disabled={busy}
                                onChange={(event) =>
                                    changeCredential(
                                        'base_url',
                                        event.target.value,
                                    )
                                }
                            />
                        )}
                    </QuestionField>
                )}
                <QuestionField label="Kunci API" error={form.errors.api_key}>
                    {(id) => (
                        <PasswordInput
                            id={id}
                            value={form.data.api_key}
                            autoComplete="new-password"
                            maxLength={4096}
                            disabled={busy}
                            onChange={(event) =>
                                changeCredential('api_key', event.target.value)
                            }
                        />
                    )}
                </QuestionField>
                {connection?.has_key && (
                    <p className="text-sm text-muted-foreground">
                        Kosongkan kunci API untuk memakai kunci tersimpan pada
                        tujuan yang sama.
                    </p>
                )}
                <div className="flex flex-wrap items-end gap-2">
                    <div className="min-w-0 flex-1">
                        <QuestionField label="ID model" error={modelError}>
                            {(id) => (
                                <Input
                                    id={id}
                                    value={model}
                                    maxLength={255}
                                    disabled={busy}
                                    placeholder="Masukkan ID model atau ambil dari provider"
                                    onChange={(event) =>
                                        setModel(event.target.value)
                                    }
                                />
                            )}
                        </QuestionField>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={addModel}
                    >
                        Aktifkan model
                    </Button>
                </div>
                <AiConnectionChecks
                    key={revision}
                    getDraft={() => ({
                        connection_id: connection?.id ?? null,
                        provider: form.data.provider,
                        base_url: form.data.base_url,
                        api_key: form.data.api_key,
                        model: model.trim(),
                    })}
                    model={model.trim()}
                    onPick={setModel}
                    onBusy={setBusy}
                />
                <InputError
                    message={
                        form.errors.models ??
                        Object.entries(form.errors).find(([field]) =>
                            field.startsWith('models.'),
                        )?.[1]
                    }
                />
                {form.data.models.length > 0 && (
                    <ul
                        aria-label="Model yang diaktifkan"
                        className="divide-y rounded-md border"
                    >
                        {form.data.models.map((id) => (
                            <li
                                key={id}
                                className="flex items-center gap-2 px-3 py-1 text-sm"
                            >
                                <button
                                    type="button"
                                    onClick={() => setModel(id)}
                                    disabled={busy}
                                    className="min-w-0 flex-1 text-start break-words underline-offset-4 hover:underline"
                                >
                                    {id}
                                </button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={'Nonaktifkan model ' + id}
                                    onClick={() =>
                                        form.setData(
                                            'models',
                                            form.data.models.filter(
                                                (entry) => entry !== id,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.active}
                        onChange={(event) =>
                            form.setData('active', event.target.checked)
                        }
                    />
                    Koneksi aktif
                </label>
                <InputError message={form.errors.active} />
            </fieldset>
            <Button disabled={form.processing || busy}>Simpan koneksi</Button>
        </form>
    );
}

export function AiConnectionChecks({
    getDraft,
    model,
    onPick,
    onBusy,
}: {
    getDraft: () => Credentials & { model: string };
    model?: string;
    onPick?: (model: string) => void;
    onBusy?: (busy: boolean) => void;
}) {
    const request = useHttp<
        Credentials & { model: string; cursor: string | null },
        Diagnostics
    >(null, {
        connection_id: null,
        provider: '',
        base_url: '',
        api_key: '',
        model: '',
        cursor: null,
    });
    const [options, setOptions] = useState<ProviderModel[]>([]);
    const [cursor, setCursor] = useState<string | null>(null);
    const [probeResult, setProbeResult] = useState<{
        model: string;
        latency: number;
    }>();
    const [failure, setFailure] = useState<string>();

    async function run(
        action: 'discover' | 'probe',
        page: string | null = null,
    ) {
        const draft = getDraft();
        if (request.processing) {
            return;
        }
        setFailure(undefined);
        setProbeResult(undefined);
        request.clearErrors();
        if (action === 'discover' && page === null) {
            setOptions([]);
            setCursor(null);
        }
        onBusy?.(true);
        let validationFailed = false;

        try {
            request.transform(() => ({ ...draft, cursor: page }));
            const result = await request.submit(
                action === 'discover' ? discover() : probe(),
                {
                    onError: () => {
                        validationFailed = true;
                    },
                },
            );
            if (!result.ok) {
                setFailure(result.message);
            } else if ('latency_ms' in result) {
                setProbeResult({
                    model: draft.model,
                    latency: result.latency_ms,
                });
            } else {
                setOptions((current) => [
                    ...new Map([
                        ...current.map((item) => [item.id, item] as const),
                        ...result.models.map(
                            (item) => [item.id, item] as const,
                        ),
                    ]).values(),
                ]);
                setCursor(result.next_cursor);
                if (!result.models.length && page === null) {
                    setFailure(
                        'Provider belum mengembalikan model. Masukkan ID model secara manual.',
                    );
                }
            }
        } catch {
            if (!validationFailed) {
                setFailure('Permintaan ke provider gagal. Coba lagi.');
            }
        } finally {
            request.transform((data) => data);
            onBusy?.(false);
        }
    }

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap gap-2">
                {onPick && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={request.processing}
                        onClick={() => void run('discover')}
                    >
                        Ambil daftar model
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={request.processing || model === ''}
                    onClick={() => void run('probe')}
                >
                    Tes koneksi
                </Button>
            </div>
            {request.processing && (
                <p role="status" className="text-sm">
                    Menghubungi provider…
                </p>
            )}
            <InputError
                role="alert"
                message={failure ?? Object.values(request.errors)[0]}
            />
            {probeResult &&
                (model === undefined || probeResult.model === model) && (
                    <p role="status" className="text-sm">
                        Tes berhasil · {probeResult.model} ·{' '}
                        {probeResult.latency} ms
                    </p>
                )}
            {options.length > 0 && (
                <QuestionField label="Pilihan dari provider">
                    {(id) => (
                        <QuestionSelect
                            id={id}
                            value=""
                            disabled={request.processing}
                            onChange={(event) => onPick?.(event.target.value)}
                        >
                            <option value="">Pilih model lalu aktifkan</option>
                            {options.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.label === option.id
                                        ? option.id
                                        : option.label + ' · ' + option.id}
                                </option>
                            ))}
                        </QuestionSelect>
                    )}
                </QuestionField>
            )}
            {cursor !== null && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={request.processing}
                    onClick={() => void run('discover', cursor)}
                >
                    Muat model berikutnya
                </Button>
            )}
        </div>
    );
}
