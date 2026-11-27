import { Form, Link } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { AcademicRecordForm } from '@/components/organizations/academic-record-form';
import type {
    AcademicRecord,
    CategoryOption,
} from '@/components/organizations/academic-record-form';
import { ConfirmRemoval } from '@/components/organizations/confirm-removal';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Pagination } from '@/components/organizations/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import academicYears from '@/routes/organizations/academic-years';
import categories from '@/routes/organizations/categories';
import subjects from '@/routes/organizations/subjects';
import type { AcademicKind, Paginated } from '@/types/organization';

const sections = {
    academicYears: {
        title: 'Tahun akademik',
        label: 'tahun akademik',
        routes: academicYears,
    },
    subjects: {
        title: 'Mata pelajaran',
        label: 'mata pelajaran',
        routes: subjects,
    },
    categories: {
        title: 'Kategori soal',
        label: 'kategori',
        routes: categories,
    },
};

function recordDetail(
    record: AcademicRecord,
    kind: AcademicKind,
): string | undefined {
    switch (kind) {
        case 'academicYears':
            return [record.starts_on, record.ends_on]
                .filter(Boolean)
                .join(' – ');
        case 'subjects':
            return record.code ?? undefined;
        case 'categories':
            return record.parent
                ? 'Induk: ' + record.parent.name
                : 'Kategori utama';
    }
}

type Props = {
    kind: AcademicKind;
    filters: { search: string; status: string };
    records: Paginated<AcademicRecord>;
    parents?: CategoryOption[];
};

export default function AcademicStructure(props: Props) {
    const organization = useOrganization();

    return <AcademicList key={organization.id + props.kind} {...props} />;
}

function AcademicList({ kind, filters, records, parents = [] }: Props) {
    const organization = useOrganization();
    const [editor, setEditor] = useState<{ record: AcademicRecord | null }>();
    const section = sections[kind];
    const routes = section.routes;

    return (
        <OrganizationPage
            title={section.title}
            action={
                organization.canManage && (
                    <Button onClick={() => setEditor({ record: null })}>
                        <Plus aria-hidden />
                        Tambah {section.label}
                    </Button>
                )
            }
        >
            <Form
                key={filters.search + '/' + filters.status}
                action={routes.index(organization.id)}
                className="flex flex-wrap items-start gap-2"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="w-full space-y-1 sm:max-w-72">
                            <Label
                                htmlFor="academic-search"
                                className="sr-only"
                            >
                                Cari nama
                            </Label>
                            <Input
                                id="academic-search"
                                name="search"
                                type="search"
                                placeholder="Cari nama"
                                maxLength={150}
                                defaultValue={filters.search}
                            />
                            <InputError message={errors.search} />
                        </div>
                        <Label htmlFor="filter-status" className="sr-only">
                            Filter status
                        </Label>
                        <select
                            id="filter-status"
                            name="status"
                            defaultValue={filters.status}
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <option value="">Semua status</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={processing}
                        >
                            <Search aria-hidden />
                            Cari
                        </Button>
                        {(filters.search || filters.status) && (
                            <Button variant="ghost" asChild>
                                <Link href={routes.index(organization.id)}>
                                    Reset filter
                                </Link>
                            </Button>
                        )}
                    </>
                )}
            </Form>

            <div className="overflow-hidden rounded-xl border">
                {records.data.length > 0 ? (
                    <ul className="divide-y">
                        {records.data.map((record) => {
                            const detail = recordDetail(record, kind);

                            return (
                                <li
                                    key={record.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4 sm:p-5"
                                >
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <p className="font-medium break-words">
                                            {record.name}
                                        </p>
                                        {detail && (
                                            <p className="text-sm text-muted-foreground">
                                                {detail}
                                            </p>
                                        )}
                                        {record.description && (
                                            <p className="text-sm break-words text-muted-foreground">
                                                {record.description}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge
                                            variant={
                                                record.is_active
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {record.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif'}
                                        </Badge>
                                        {organization.canManage && (
                                            <>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setEditor({ record })
                                                    }
                                                    aria-label={
                                                        'Ubah ' + record.name
                                                    }
                                                >
                                                    Ubah
                                                </Button>
                                                <ConfirmRemoval
                                                    action={routes.destroy([
                                                        organization.id,
                                                        record.id,
                                                    ])}
                                                    errorBag={
                                                        'delete-' + record.id
                                                    }
                                                    errorField={
                                                        kind === 'categories'
                                                            ? 'category'
                                                            : kind ===
                                                                'subjects'
                                                              ? 'subject'
                                                              : undefined
                                                    }
                                                    name={record.name}
                                                    description="Data yang dihapus tidak dapat dipulihkan."
                                                />
                                            </>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                ) : (
                    <p className="p-5 text-sm text-muted-foreground">
                        {filters.search || filters.status
                            ? 'Tidak ada hasil yang cocok.'
                            : 'Belum ada ' + section.label + '.'}
                    </p>
                )}
            </div>
            <Pagination
                records={records}
                pageHref={(page) =>
                    routes.index(organization.id, {
                        query: { ...filters, page },
                    })
                }
            />

            {organization.canManage && editor && (
                <Sheet
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setEditor(undefined);
                        }
                    }}
                >
                    <SheetContent className="gap-0">
                        <SheetHeader className="border-b">
                            <SheetTitle>
                                {editor.record ? 'Ubah ' : 'Tambah '}
                                {section.label}
                            </SheetTitle>
                            <SheetDescription>
                                {organization.name}
                            </SheetDescription>
                        </SheetHeader>
                        <AcademicRecordForm
                            action={
                                editor.record
                                    ? routes.update.patch([
                                          organization.id,
                                          editor.record.id,
                                      ])
                                    : routes.store(organization.id)
                            }
                            kind={kind}
                            record={editor.record}
                            parents={parents}
                            onSuccess={() => setEditor(undefined)}
                        />
                    </SheetContent>
                </Sheet>
            )}
        </OrganizationPage>
    );
}
