import { Form, Link } from '@inertiajs/react';
import { ArrowRight, Download, Upload } from 'lucide-react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Pagination } from '@/components/organizations/pagination';
import { QuestionField } from '@/components/questions/question-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, show, store, template } from '@/routes/organizations/imports';
import { importStatuses } from '@/types/document-import';
import type { ImportBatchSummary } from '@/types/document-import';
import type { Paginated } from '@/types/organization';

export default function ImportIndex({
    imports,
    maxUploadMb,
    canUseAi,
    templateVersion,
}: {
    imports: Paginated<ImportBatchSummary>;
    maxUploadMb: number;
    canUseAi: boolean;
    templateVersion: string;
}) {
    const organization = useOrganization();

    return (
        <OrganizationPage
            title="Impor dokumen"
            action={
                <div className="flex flex-wrap gap-2">
                    {['docx', 'rtf'].map((format) => (
                        <Button
                            key={format}
                            asChild
                            variant="outline"
                            size="sm"
                        >
                            <a
                                href={template.url([organization.id, format], {
                                    query: { v: templateVersion },
                                })}
                            >
                                <Download aria-hidden /> Template{' '}
                                {format.toUpperCase()} v{templateVersion}
                            </a>
                        </Button>
                    ))}
                </div>
            }
        >
            <Form
                action={store(organization.id)}
                className="space-y-4 rounded-xl border p-4 sm:p-5"
            >
                {({ processing, errors, progress }) => (
                    <>
                        <QuestionField
                            label="Dokumen RTF atau DOCX"
                            error={errors.document}
                        >
                            {(id) => (
                                <input
                                    id={id}
                                    name="document"
                                    type="file"
                                    accept=".rtf,.docx"
                                    required
                                    className="block w-full rounded-md border border-input bg-background text-sm file:mr-3 file:border-0 file:bg-muted file:px-3 file:py-2"
                                />
                            )}
                        </QuestionField>
                        <p className="text-sm text-muted-foreground">
                            Maksimal {maxUploadMb} MB. Setelah diproses, periksa
                            setiap soal sebelum menyimpannya ke bank soal.
                        </p>
                        {canUseAi && (
                            <div>
                                <label className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="allow_ai"
                                        value="1"
                                        className="mt-1"
                                    />
                                    Bantu kenali batas soal dengan AI. Saya
                                    telah memeriksa bahwa dokumen ini tidak
                                    berisi data pribadi siswa.
                                </label>
                                <InputError message={errors.allow_ai} />
                            </div>
                        )}
                        {progress && (
                            <progress
                                max={100}
                                value={progress.percentage ?? 0}
                                aria-label="Progres unggah"
                            />
                        )}
                        <Button disabled={processing}>
                            <Upload aria-hidden />{' '}
                            {processing ? 'Mengunggah…' : 'Unggah dokumen'}
                        </Button>
                    </>
                )}
            </Form>

            <section className="space-y-3">
                <h2 className="font-semibold">Riwayat impor</h2>
                {imports.data.length ? (
                    <ul className="divide-y overflow-hidden rounded-xl border">
                        {imports.data.map((batch) => (
                            <li key={batch.id}>
                                <Link
                                    href={show([organization.id, batch.id])}
                                    className="flex items-start justify-between gap-3 p-4 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                                >
                                    <span className="min-w-0">
                                        <span className="block font-medium break-words">
                                            {batch.original_filename}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {batch.file_type.toUpperCase()} ·{' '}
                                            {batch.total_questions} bagian soal
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <Badge variant="outline">
                                            {importStatuses[batch.status]}
                                        </Badge>
                                        <ArrowRight
                                            aria-hidden
                                            className="hidden size-4 shrink-0 sm:block"
                                        />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                        Belum ada dokumen yang diunggah.
                    </p>
                )}
            </section>

            <Pagination
                records={imports}
                pageHref={(page) => index(organization.id, { query: { page } })}
            />
        </OrganizationPage>
    );
}
