import { Form, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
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
import { index, show, store } from '@/routes/organizations/exports';
import { show as moodleSettings } from '@/routes/organizations/exports/moodle-settings';
import { index as bank } from '@/routes/organizations/questions';
import { exportModes, exportStatuses } from '@/types/moodle-export';
import type { ExportSummary } from '@/types/moodle-export';
import type { Paginated } from '@/types/organization';

type Category = { id: string; name: string; parent_id: string | null };

function categoryPath(category: Category, others: Map<string, Category>) {
    const names = [category.name];
    const seen = new Set([category.id]);
    let parent = category.parent_id;

    while (parent && !seen.has(parent)) {
        const record = others.get(parent);
        if (!record) {
            break;
        }

        names.unshift(record.name);
        seen.add(parent);
        parent = record.parent_id;
    }

    return names.join(' › ');
}

export default function MoodleExports({
    exports,
    categories,
    maxQuestions,
}: {
    exports: Paginated<ExportSummary>;
    categories: Category[];
    maxQuestions: number;
}) {
    const organization = useOrganization();
    const byId = new Map(categories.map((category) => [category.id, category]));
    const options = categories
        .map((category) => ({
            id: category.id,
            name: categoryPath(category, byId),
        }))
        .sort((left, right) => left.name.localeCompare(right.name, 'id-ID'));

    return (
        <OrganizationPage
            title="Ekspor Moodle"
            action={
                <div className="flex flex-wrap gap-2">
                    {organization.canManage && (
                        <Button variant="outline" asChild>
                            <Link href={moodleSettings(organization.id)}>
                                Pengaturan Moodle
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={bank(organization.id)}>Bank soal</Link>
                    </Button>
                </div>
            }
        >
            <section className="space-y-3 rounded-xl border p-4 sm:p-5">
                <h2 className="font-semibold">Ekspor kategori</h2>
                <p className="text-sm text-muted-foreground">
                    Ekspor ini mencakup subkategori, dengan batas {maxQuestions}{' '}
                    soal per berkas.
                </p>
                {options.length > 0 ? (
                    <Form action={store(organization.id)}>
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="mode"
                                    value="category"
                                />
                                <div className="flex flex-wrap items-end gap-3">
                                    <div className="min-w-52 flex-1">
                                        <QuestionField
                                            label="Kategori"
                                            error={errors.category_id}
                                        >
                                            {(id) => (
                                                <QuestionSelect
                                                    id={id}
                                                    name="category_id"
                                                    defaultValue=""
                                                    required
                                                >
                                                    <option value="" disabled>
                                                        Pilih kategori
                                                    </option>
                                                    {options.map(
                                                        ({
                                                            id: categoryId,
                                                            name,
                                                        }) => (
                                                            <option
                                                                key={categoryId}
                                                                value={
                                                                    categoryId
                                                                }
                                                            >
                                                                {name}
                                                            </option>
                                                        ),
                                                    )}
                                                </QuestionSelect>
                                            )}
                                        </QuestionField>
                                    </div>
                                    <Button disabled={processing}>
                                        {processing
                                            ? 'Menyiapkan…'
                                            : 'Ekspor kategori'}
                                    </Button>
                                </div>
                                <InputError
                                    role="alert"
                                    message={errors.export}
                                />
                            </>
                        )}
                    </Form>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Belum ada kategori. Anda dapat mengekspor soal dari Bank
                        Soal.
                    </p>
                )}
            </section>

            <section className="space-y-3">
                <h2 className="font-semibold">Riwayat ekspor</h2>
                {exports.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada ekspor Moodle.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {exports.data.map((job) => (
                            <li key={job.id}>
                                <Link
                                    href={show([organization.id, job.id])}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-muted"
                                >
                                    <span className="text-sm font-medium">
                                        {job.format === 'moodle_mbz'
                                            ? 'Paket kuis .mbz'
                                            : exportModes[job.mode]}{' '}
                                        · {job.question_count} soal
                                        <span className="mt-1 block text-xs text-muted-foreground">
                                            {new Date(
                                                job.created_at,
                                            ).toLocaleString('id-ID')}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <Badge variant="outline">
                                            {exportStatuses[job.status]}
                                        </Badge>
                                        <ArrowRight
                                            aria-hidden
                                            className="size-4"
                                        />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination
                    records={exports}
                    pageHref={(page) =>
                        index(organization.id, { query: { page } })
                    }
                />
            </section>
        </OrganizationPage>
    );
}
