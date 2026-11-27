import { Form, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { QuestionSelect } from '@/components/questions/question-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/organizations';
import { index as academicYears } from '@/routes/organizations/academic-years';
import { index as categories } from '@/routes/organizations/categories';
import { index as subjects } from '@/routes/organizations/subjects';

export default function OrganizationOverview({
    counts,
    requiresReview,
    allowsImportAi,
}: {
    requiresReview: boolean;
    allowsImportAi: boolean;
    counts: { academicYears: number; subjects: number; categories: number };
}) {
    const organization = useOrganization();
    const sections = [
        {
            name: 'Tahun akademik',
            count: counts.academicYears,
            link: academicYears(organization.id),
        },
        {
            name: 'Mata pelajaran',
            count: counts.subjects,
            link: subjects(organization.id),
        },
        {
            name: 'Kategori soal',
            count: counts.categories,
            link: categories(organization.id),
        },
    ];

    return (
        <OrganizationPage title="Ringkasan">
            <ul className="grid gap-3 sm:grid-cols-3">
                {sections.map((section) => (
                    <li key={section.name}>
                        <Link
                            href={section.link}
                            className="block rounded-xl border bg-card p-5 transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <span className="flex items-center justify-between gap-2 text-sm font-medium">
                                {section.name}
                                <ArrowRight className="size-4" aria-hidden />
                            </span>
                            <span className="mt-3 block text-3xl font-semibold tabular-nums">
                                {section.count}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>

            {organization.canManage && (
                <section className="max-w-xl space-y-4 rounded-xl border p-5 sm:p-6">
                    <h2 className="text-lg font-semibold">
                        Pengaturan organisasi
                    </h2>
                    <Form action={update(organization.id)} setDefaultsOnSuccess>
                        {({ errors, processing, isDirty }) => (
                            <div className="space-y-3">
                                <Label htmlFor="organization-name">
                                    Nama organisasi
                                </Label>
                                <Input
                                    id="organization-name"
                                    name="name"
                                    defaultValue={organization.name}
                                    maxLength={255}
                                    required
                                />
                                <InputError message={errors.name} />
                                <Label htmlFor="organization-review-required">
                                    Review soal
                                </Label>
                                <QuestionSelect
                                    id="organization-review-required"
                                    name="review_required"
                                    defaultValue={requiresReview ? '1' : '0'}
                                >
                                    <option value="1">
                                        Wajib melalui reviewer
                                    </option>
                                    <option value="0">
                                        Boleh disetujui langsung
                                    </option>
                                </QuestionSelect>
                                <InputError message={errors.review_required} />

                                <Label htmlFor="organization-import-ai">
                                    Bantuan AI saat impor soal
                                </Label>
                                <QuestionSelect
                                    id="organization-import-ai"
                                    name="allow_import_ai"
                                    defaultValue={allowsImportAi ? '1' : '0'}
                                >
                                    <option value="0">Nonaktif</option>
                                    <option value="1">
                                        Izinkan jika guru menyetujui saat unggah
                                    </option>
                                </QuestionSelect>
                                <InputError message={errors.allow_import_ai} />

                                <Button disabled={processing || !isDirty}>
                                    Simpan
                                </Button>
                            </div>
                        )}
                    </Form>
                </section>
            )}
        </OrganizationPage>
    );
}
