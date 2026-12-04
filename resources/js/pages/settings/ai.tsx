import { Form, Head } from '@inertiajs/react';
import type { FormComponentRef } from '@inertiajs/core';
import { useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import {
    AiConnectionChecks,
    AiConnections,
} from '@/components/settings-ai-connections';
import type { AiCatalog } from '@/components/settings-ai-connections';
import { QuestionSelect } from '@/components/questions/question-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, reset, update } from '@/routes/ai-settings';
import { aiProviders } from '@/types/ai-assistant';

type Connection = {
    model: string | null;
    has_key: boolean;
    overridden: boolean;
};

type Assistant = Connection & {
    provider: string | null;
    base_url: string | null;
    daily_organization_jobs: number;
    daily_user_jobs: number;
    retention_days: number;
};

type DocumentImport = Connection & { url: string | null };

type Section =
    | { name: 'assistant'; settings: Assistant }
    | { name: 'document_import'; settings: DocumentImport };

type Field = {
    name: string;
    label: string;
    value: string | number | null;
    type?: 'text' | 'url' | 'number';
    min?: number;
    max?: number;
};

function SettingsSection(section: Section) {
    const { name, settings } = section;
    const [provider, setProvider] = useState(
        section.name === 'assistant'
            ? (section.settings.provider ?? 'openai')
            : '',
    );
    const legacyForm = useRef<FormComponentRef>(null);
    const [legacyModel, setLegacyModel] = useState(settings.model ?? '');
    const [revision, setRevision] = useState(0);
    const [checking, setChecking] = useState(false);
    const resetCheck = () => setRevision((current) => current + 1);
    function changeDestination() {
        legacyForm.current?.reset('api_key');
        resetCheck();
    }
    const fields: Field[] = [
        { name: 'model', label: 'Model', value: settings.model },
    ];

    if (section.name === 'assistant') {
        if (provider === 'openai_compatible') {
            fields.push({
                name: 'base_url',
                label: 'URL dasar',
                type: 'url',
                value: section.settings.base_url,
            });
        }

        fields.push(
            {
                name: 'daily_organization_jobs',
                label: 'Kuota harian per organisasi',
                type: 'number',
                min: 0,
                max: 2147483647,
                value: section.settings.daily_organization_jobs,
            },
            {
                name: 'daily_user_jobs',
                label: 'Kuota harian per pengguna',
                type: 'number',
                min: 0,
                max: 2147483647,
                value: section.settings.daily_user_jobs,
            },
            {
                name: 'retention_days',
                label: 'Retensi payload (hari)',
                type: 'number',
                min: 1,
                max: 36500,
                value: section.settings.retention_days,
            },
        );
    } else {
        fields.unshift({
            name: 'url',
            label: 'URL endpoint lengkap',
            type: 'url',
            value: section.settings.url,
        });
    }

    return (
        <section className="space-y-4 rounded-xl border p-4 sm:p-5">
            <div>
                <h2 className="font-semibold">
                    {name === 'assistant'
                        ? 'Koneksi bawaan dan kuota Asisten AI'
                        : 'AI Impor Dokumen'}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {settings.overridden
                        ? 'Pengaturan CMS aktif'
                        : 'Menggunakan konfigurasi server'}
                </p>
            </div>
            <Form
                action={update(name)}
                errorBag={name}
                resetOnSuccess={['api_key']}
                resetOnError={['api_key']}
                options={{ preserveScroll: true }}
                ref={legacyForm}
                onBefore={() => !checking}
                onSuccess={resetCheck}
                onError={resetCheck}
                className="space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        {name === 'assistant' && (
                            <div className="space-y-1.5">
                                <Label htmlFor="assistant-provider">
                                    Provider
                                </Label>
                                <QuestionSelect
                                    id="assistant-provider"
                                    name="provider"
                                    value={provider}
                                    onChange={(event) => {
                                        setProvider(event.target.value);
                                        changeDestination();
                                    }}
                                    disabled={checking}
                                    required
                                >
                                    {Object.entries(aiProviders).map(
                                        ([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </QuestionSelect>
                                <InputError message={errors.provider} />
                            </div>
                        )}
                        {fields.map((field) => (
                            <div className="space-y-1.5" key={field.name}>
                                <Label htmlFor={name + '-' + field.name}>
                                    {field.label}
                                </Label>
                                <Input
                                    id={name + '-' + field.name}
                                    name={field.name}
                                    type={field.type ?? 'text'}
                                    {...(name === 'assistant' &&
                                    field.name === 'model'
                                        ? {
                                              value: legacyModel,
                                              onChange: (event) =>
                                                  setLegacyModel(
                                                      event.target.value,
                                                  ),
                                          }
                                        : {
                                              defaultValue: field.value ?? '',
                                              onChange:
                                                  field.name === 'base_url'
                                                      ? changeDestination
                                                      : undefined,
                                          })}
                                    disabled={checking}
                                    min={field.min}
                                    max={field.max}
                                    maxLength={
                                        field.type === 'url' ? 2048 : 255
                                    }
                                    required
                                />
                                <InputError message={errors[field.name]} />
                            </div>
                        ))}
                        {name === 'assistant' && (
                            <p className="text-sm text-muted-foreground">
                                Kuota 0 menghentikan permintaan baru pada batas
                                tersebut.
                            </p>
                        )}
                        <div className="space-y-1.5">
                            <Label htmlFor={name + '-api-key'}>Kunci API</Label>
                            <PasswordInput
                                id={name + '-api-key'}
                                name="api_key"
                                autoComplete="new-password"
                                maxLength={4096}
                                disabled={checking}
                                onChange={resetCheck}
                                aria-describedby={name + '-key-status'}
                            />
                            <p
                                id={name + '-key-status'}
                                className="text-sm text-muted-foreground"
                            >
                                {settings.has_key
                                    ? 'Kunci tersedia. Kosongkan untuk mempertahankan kunci pada tujuan yang sama.'
                                    : 'Kunci belum tersedia.'}
                            </p>
                            <InputError message={errors.api_key} />
                        </div>
                        {name === 'assistant' && (
                            <AiConnectionChecks
                                key={revision}
                                model={legacyModel.trim()}
                                onPick={setLegacyModel}
                                onBusy={setChecking}
                                getDraft={() => {
                                    const data =
                                        legacyForm.current?.getFormData();
                                    const url = data?.get('base_url');
                                    const key = data?.get('api_key');
                                    return {
                                        connection_id: 'legacy',
                                        provider,
                                        base_url:
                                            typeof url === 'string' ? url : '',
                                        api_key:
                                            typeof key === 'string' ? key : '',
                                        model: legacyModel.trim(),
                                    };
                                }}
                            />
                        )}
                        <Button disabled={processing || checking}>
                            {processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </>
                )}
            </Form>
            {settings.overridden && (
                <Form action={reset(name)} options={{ preserveScroll: true }}>
                    {({ processing }) => (
                        <Button variant="outline" disabled={processing}>
                            Gunakan konfigurasi server
                        </Button>
                    )}
                </Form>
            )}
        </section>
    );
}

export default function Ai({
    assistant,
    documentImport,
    catalog,
}: {
    assistant: Assistant;
    documentImport: DocumentImport;
    catalog: AiCatalog;
}) {
    return (
        <>
            <Head title="Pengaturan AI" />
            <div className="space-y-5">
                <Heading
                    variant="small"
                    title="Pengaturan AI"
                    description="Konfigurasi ini berlaku untuk seluruh organisasi."
                />
                <AiConnections
                    key={JSON.stringify(catalog)}
                    catalog={catalog}
                />
                <SettingsSection
                    key={'assistant-' + JSON.stringify(assistant)}
                    name="assistant"
                    settings={assistant}
                />
                <SettingsSection
                    key={'import-' + JSON.stringify(documentImport)}
                    name="document_import"
                    settings={documentImport}
                />
            </div>
        </>
    );
}

Ai.layout = {
    breadcrumbs: [{ title: 'Pengaturan AI', href: edit() }],
};
