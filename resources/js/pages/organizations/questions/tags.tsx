import { Form } from '@inertiajs/react';
import { ConfirmRemoval } from '@/components/organizations/confirm-removal';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Pagination } from '@/components/organizations/pagination';
import { QuestionField } from '@/components/questions/question-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/organizations/tags';
import type { Paginated } from '@/types/organization';

type Tag = { id: string; name: string };

export default function QuestionTags({ tags }: { tags: Paginated<Tag> }) {
    const organization = useOrganization();

    return (
        <OrganizationPage title="Tag soal">
            <Form
                action={store(organization.id)}
                errorBag="addTag"
                resetOnSuccess
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="min-w-48 flex-1">
                            <QuestionField
                                label="Nama tag baru"
                                error={errors.name}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        name="name"
                                        required
                                        maxLength={100}
                                    />
                                )}
                            </QuestionField>
                        </div>
                        <Button disabled={processing}>Tambah tag</Button>
                    </>
                )}
            </Form>
            {tags.data.length > 0 ? (
                <ul className="divide-y overflow-hidden rounded-xl border">
                    {tags.data.map((tag) => (
                        <li
                            key={tag.id}
                            className="flex flex-wrap items-end gap-2 p-4"
                        >
                            <Form
                                key={tag.name}
                                action={update.patch([organization.id, tag.id])}
                                errorBag={'tag-' + tag.id}
                                options={{ preserveScroll: true }}
                                className="flex min-w-48 flex-1 flex-wrap items-end gap-2"
                            >
                                {({ errors, processing, isDirty }) => (
                                    <>
                                        <div className="min-w-48 flex-1">
                                            <QuestionField
                                                label={'Nama tag ' + tag.name}
                                                error={errors.name}
                                            >
                                                {(id) => (
                                                    <Input
                                                        id={id}
                                                        name="name"
                                                        defaultValue={tag.name}
                                                        required
                                                        maxLength={100}
                                                    />
                                                )}
                                            </QuestionField>
                                        </div>
                                        <Button
                                            variant="outline"
                                            disabled={processing || !isDirty}
                                        >
                                            Simpan
                                        </Button>
                                    </>
                                )}
                            </Form>
                            <ConfirmRemoval
                                action={destroy([organization.id, tag.id])}
                                errorBag={'delete-' + tag.id}
                                name={tag.name}
                                errorField="tag"
                                description="Tag ini akan dihapus dari daftar tag organisasi."
                            />
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                    Belum ada tag.
                </p>
            )}
            <Pagination
                records={tags}
                pageHref={(page) => index(organization.id, { query: { page } })}
            />
        </OrganizationPage>
    );
}
