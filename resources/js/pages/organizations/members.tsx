import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { ConfirmRemoval } from '@/components/organizations/confirm-removal';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Pagination } from '@/components/organizations/pagination';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    destroy,
    index,
    store,
    storeAccount,
    update,
} from '@/routes/organizations/memberships';
import type { OrganizationRole, Paginated } from '@/types/organization';

const roles: Record<OrganizationRole, string> = {
    administrator: 'Administrator',
    teacher: 'Guru',
    reviewer: 'Reviewer',
};

type Membership = {
    id: string;
    role: OrganizationRole;
    user: { name: string; email: string };
};

function RoleInput({
    id,
    role = 'teacher',
}: {
    id: string;
    role?: OrganizationRole;
}) {
    return (
        <select
            name="role"
            id={id}
            defaultValue={role}
            className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
        >
            {Object.entries(roles).map(([value, label]) => (
                <option key={value} value={value}>
                    {label}
                </option>
            ))}
        </select>
    );
}

function CreateMemberAccount({ organizationId }: { organizationId: string }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button">Buat akun anggota</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Buat akun anggota</DialogTitle>
                    <DialogDescription>
                        Akun baru bisa langsung masuk dengan email dan kata
                        sandi awal.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={storeAccount(organizationId)}
                    errorBag="createMemberAccount"
                    resetOnSuccess
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="account-name">
                                    Nama lengkap
                                </Label>
                                <Input
                                    id="account-name"
                                    name="name"
                                    autoComplete="name"
                                    maxLength={255}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="account-email">Email</Label>
                                <Input
                                    id="account-email"
                                    name="email"
                                    type="email"
                                    autoComplete="off"
                                    maxLength={255}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="account-role">Peran</Label>
                                <RoleInput id="account-role" />
                                <InputError message={errors.role} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="account-password">
                                    Kata sandi awal
                                </Label>
                                <PasswordInput
                                    id="account-password"
                                    name="password"
                                    autoComplete="new-password"
                                    required
                                />
                                <InputError message={errors.password} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="account-password-confirmation">
                                    Konfirmasi kata sandi
                                </Label>
                                <PasswordInput
                                    id="account-password-confirmation"
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                    required
                                />
                            </div>
                            <DialogFooter>
                                <Button disabled={processing}>
                                    {processing
                                        ? 'Menyimpan…'
                                        : 'Buat akun dan tambah anggota'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function OrganizationMembers({
    memberships,
}: {
    memberships: Paginated<Membership>;
}) {
    const organization = useOrganization();

    return (
        <OrganizationPage
            title="Anggota"
            action={<CreateMemberAccount organizationId={organization.id} />}
        >
            <section className="space-y-3 rounded-xl border p-5">
                <h2 className="font-semibold">Tambah anggota</h2>
                <Form
                    action={store(organization.id)}
                    errorBag="addMember"
                    resetOnSuccess
                >
                    {({ errors, processing }) => (
                        <div className="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_10rem_auto]">
                            <div className="space-y-2">
                                <Label htmlFor="member-email">
                                    Email akun terdaftar
                                </Label>
                                <Input
                                    id="member-email"
                                    name="email"
                                    type="email"
                                    maxLength={255}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="new-member-role">Peran</Label>
                                <RoleInput id="new-member-role" />
                                <InputError message={errors.role} />
                            </div>
                            <Button className="sm:mt-5" disabled={processing}>
                                Tambah
                            </Button>
                        </div>
                    )}
                </Form>
            </section>

            <section className="overflow-hidden rounded-xl border">
                <h2 className="sr-only">Daftar anggota</h2>
                {memberships.data.length > 0 ? (
                    <ul className="divide-y">
                        {memberships.data.map((membership) => (
                            <li
                                key={membership.id}
                                className="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium break-words">
                                        {membership.user.name}
                                    </p>
                                    <p className="text-sm break-all text-muted-foreground">
                                        {membership.user.email}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-start gap-2">
                                    <Form
                                        key={membership.role}
                                        action={update.patch([
                                            organization.id,
                                            membership.id,
                                        ])}
                                        errorBag={'role-' + membership.id}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ errors, processing, isDirty }) => (
                                            <>
                                                <div className="flex items-center gap-2">
                                                    <Label
                                                        htmlFor={membership.id}
                                                        className="sr-only"
                                                    >
                                                        Peran{' '}
                                                        {membership.user.name}
                                                    </Label>
                                                    <RoleInput
                                                        id={membership.id}
                                                        role={membership.role}
                                                    />
                                                    <Button
                                                        variant="outline"
                                                        disabled={
                                                            processing ||
                                                            !isDirty
                                                        }
                                                    >
                                                        Simpan
                                                    </Button>
                                                </div>
                                                <InputError
                                                    className="mt-2"
                                                    message={errors.role}
                                                />
                                            </>
                                        )}
                                    </Form>
                                    <ConfirmRemoval
                                        action={destroy([
                                            organization.id,
                                            membership.id,
                                        ])}
                                        errorBag={'remove-' + membership.id}
                                        errorField="membership"
                                        name={membership.user.name}
                                        description="Pengguna ini akan kehilangan akses ke organisasi."
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="p-5 text-sm text-muted-foreground">
                        Belum ada anggota.
                    </p>
                )}
            </section>
            <Pagination
                records={memberships}
                pageHref={(page) => index(organization.id, { query: { page } })}
            />
        </OrganizationPage>
    );
}
