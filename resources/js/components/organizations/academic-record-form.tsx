import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SheetClose, SheetFooter } from '@/components/ui/sheet';
import type { AcademicKind } from '@/types/organization';
import type { RouteDefinition } from '@/wayfinder';

export type AcademicRecord = {
    id: string;
    name: string;
    is_active: boolean;
    starts_on?: string | null;
    ends_on?: string | null;
    code?: string | null;
    description?: string | null;
    parent_id?: string | null;
    parent?: { id: string; name: string } | null;
    sort_order?: number;
};

export type CategoryOption = Pick<AcademicRecord, 'id' | 'name' | 'parent_id'>;

function categoryPath(
    category: CategoryOption,
    categories: Map<string, CategoryOption>,
) {
    const names = [category.name];
    const seen = new Set([category.id]);
    let parentId = category.parent_id;

    while (parentId && !seen.has(parentId)) {
        const parent = categories.get(parentId);

        if (!parent) {
            break;
        }

        names.unshift(parent.name);
        seen.add(parent.id);
        parentId = parent.parent_id;
    }

    return names.join(' / ');
}

export function AcademicRecordForm({
    action,
    kind,
    record,
    parents,
    onSuccess,
}: {
    action: RouteDefinition<'post' | 'patch'>;
    kind: AcademicKind;
    record: AcademicRecord | null;
    parents: CategoryOption[];
    onSuccess: () => void;
}) {
    const categoryMap = new Map(parents.map((parent) => [parent.id, parent]));

    return (
        <Form
            action={action}
            errorBag="academicRecord"
            onSuccess={onSuccess}
            options={{ preserveScroll: true }}
            className="flex min-h-0 flex-1 flex-col"
        >
            {({ errors, processing }) => (
                <>
                    <div className="space-y-4 overflow-y-auto px-5 py-3">
                        <div className="space-y-2">
                            <Label htmlFor="academic-name">Nama</Label>
                            <Input
                                id="academic-name"
                                name="name"
                                defaultValue={record?.name}
                                maxLength={255}
                                required
                            />
                            <InputError message={errors.name} />
                        </div>

                        {kind === 'academicYears' && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="min-w-0 space-y-2">
                                    <Label htmlFor="starts-on">
                                        Tanggal mulai
                                    </Label>
                                    <Input
                                        id="starts-on"
                                        name="starts_on"
                                        type="date"
                                        defaultValue={record?.starts_on ?? ''}
                                    />
                                    <InputError message={errors.starts_on} />
                                </div>
                                <div className="min-w-0 space-y-2">
                                    <Label htmlFor="ends-on">
                                        Tanggal selesai
                                    </Label>
                                    <Input
                                        id="ends-on"
                                        name="ends_on"
                                        type="date"
                                        defaultValue={record?.ends_on ?? ''}
                                    />
                                    <InputError message={errors.ends_on} />
                                </div>
                            </div>
                        )}

                        {kind === 'subjects' && (
                            <div className="space-y-2">
                                <Label htmlFor="subject-code">Kode</Label>
                                <Input
                                    id="subject-code"
                                    name="code"
                                    defaultValue={record?.code ?? ''}
                                    maxLength={50}
                                />
                                <InputError message={errors.code} />
                            </div>
                        )}

                        {kind === 'categories' && (
                            <>
                                <div className="space-y-2">
                                    <Label htmlFor="category-parent">
                                        Kategori induk
                                    </Label>
                                    <select
                                        id="category-parent"
                                        name="parent_id"
                                        defaultValue={record?.parent_id ?? ''}
                                        className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
                                    >
                                        <option value="">Tanpa induk</option>
                                        {parents
                                            .filter(
                                                (parent) =>
                                                    parent.id !== record?.id,
                                            )
                                            .map((parent) => (
                                                <option
                                                    key={parent.id}
                                                    value={parent.id}
                                                >
                                                    {categoryPath(
                                                        parent,
                                                        categoryMap,
                                                    )}
                                                </option>
                                            ))}
                                    </select>
                                    <InputError message={errors.parent_id} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="category-order">
                                        Urutan
                                    </Label>
                                    <Input
                                        id="category-order"
                                        name="sort_order"
                                        type="number"
                                        min={0}
                                        max={2147483647}
                                        defaultValue={record?.sort_order ?? 0}
                                        required
                                    />
                                    <InputError message={errors.sort_order} />
                                </div>
                            </>
                        )}

                        {kind !== 'academicYears' && (
                            <div className="space-y-2">
                                <Label htmlFor="academic-description">
                                    Deskripsi
                                </Label>
                                <textarea
                                    id="academic-description"
                                    name="description"
                                    defaultValue={record?.description ?? ''}
                                    maxLength={2000}
                                    rows={3}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
                                />
                                <InputError message={errors.description} />
                            </div>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="academic-status">Status</Label>
                            <select
                                id="academic-status"
                                name="is_active"
                                defaultValue={
                                    record?.is_active === false ? '0' : '1'
                                }
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <option value="1">Aktif</option>
                                <option value="0">Nonaktif</option>
                            </select>
                            <InputError message={errors.is_active} />
                        </div>
                    </div>
                    <SheetFooter className="flex-row justify-end border-t">
                        <SheetClose asChild>
                            <Button type="button" variant="outline">
                                Batal
                            </Button>
                        </SheetClose>
                        <Button type="submit" disabled={processing}>
                            Simpan
                        </Button>
                    </SheetFooter>
                </>
            )}
        </Form>
    );
}
