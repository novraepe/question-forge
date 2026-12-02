import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { QuestionField } from '@/components/questions/question-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/organizations/exports';
import { update } from '@/routes/organizations/exports/moodle-settings';
import type { MoodleCourse } from '@/types/moodle-export';

type Course = MoodleCourse & { teacher_ids: string[] };
type Settings = { enabled: boolean; base_url: string; courses: Course[] };

export default function MoodleSettings({
    settings,
    builderEnabled,
    teachers,
}: {
    settings: Settings;
    builderEnabled: boolean;
    teachers: { id: string; name: string }[];
}) {
    const organization = useOrganization();
    const form = useForm<Settings>(settings);
    const [keys, setKeys] = useState(settings.courses.map((_, index) => index));
    const nextKey = useRef(keys.length);

    function updateCourse(position: number, patch: Partial<Course>) {
        form.setData(
            'courses',
            form.data.courses.map((course, index) =>
                index === position ? { ...course, ...patch } : course,
            ),
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(organization.id), { preserveScroll: true });
    }

    return (
        <OrganizationPage
            title="Pengaturan Moodle"
            action={
                <Button variant="outline" asChild>
                    <Link href={index(organization.id)}>Riwayat ekspor</Link>
                </Button>
            }
        >
            <form
                className="space-y-5 rounded-xl border p-4 sm:p-5"
                onSubmit={submit}
            >
                <QuestionField
                    label="Alamat Moodle"
                    error={form.errors.base_url}
                >
                    {(id) => (
                        <Input
                            id={id}
                            type="url"
                            required={form.data.enabled}
                            placeholder="https://moodle.sekolah.id"
                            value={form.data.base_url}
                            onChange={(event) =>
                                form.setData('base_url', event.target.value)
                            }
                        />
                    )}
                </QuestionField>
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.enabled}
                        onChange={(event) =>
                            form.setData('enabled', event.target.checked)
                        }
                    />
                    Aktifkan paket kuis untuk organisasi
                </label>
                {!builderEnabled && (
                    <p className="text-sm text-muted-foreground">
                        Pembuat paket belum aktif di server QuestionForge.
                    </p>
                )}
                <p className="text-sm text-muted-foreground">
                    Di Moodle, berikan izin memulihkan aktivitas dan mengelola
                    kuis hanya pada kursus yang sesuai untuk tiap guru.
                </p>
                {form.data.courses.map((course, position) => (
                    <section
                        key={keys[position]}
                        className="space-y-3 rounded-lg border p-3"
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <QuestionField
                                label="ID kursus Moodle"
                                error={form.errors[`courses.${position}.id`]}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        type="number"
                                        min={1}
                                        max={2147483647}
                                        required
                                        value={course.id || ''}
                                        onChange={(event) =>
                                            updateCourse(position, {
                                                id: Number(event.target.value),
                                            })
                                        }
                                    />
                                )}
                            </QuestionField>
                            <QuestionField
                                label="Nama kursus"
                                error={form.errors[`courses.${position}.name`]}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        required
                                        maxLength={255}
                                        value={course.name}
                                        onChange={(event) =>
                                            updateCourse(position, {
                                                name: event.target.value,
                                            })
                                        }
                                    />
                                )}
                            </QuestionField>
                        </div>
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">
                                Guru yang dapat memilih kursus
                            </legend>
                            {teachers.map((teacher) => (
                                <label
                                    key={teacher.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={course.teacher_ids.includes(
                                            teacher.id,
                                        )}
                                        onChange={(event) =>
                                            updateCourse(position, {
                                                teacher_ids: event.target
                                                    .checked
                                                    ? [
                                                          ...course.teacher_ids,
                                                          teacher.id,
                                                      ]
                                                    : course.teacher_ids.filter(
                                                          (id) =>
                                                              id !== teacher.id,
                                                      ),
                                            })
                                        }
                                    />
                                    {teacher.name}
                                </label>
                            ))}
                        </fieldset>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                form.setData(
                                    'courses',
                                    form.data.courses.filter(
                                        (_, index) => index !== position,
                                    ),
                                );
                                setKeys(
                                    keys.filter(
                                        (_, index) => index !== position,
                                    ),
                                );
                                form.clearErrors();
                            }}
                        >
                            Hapus kursus
                        </Button>
                    </section>
                ))}
                <InputError message={Object.values(form.errors)[0]} />
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            const key = nextKey.current++;
                            setKeys([...keys, key]);
                            form.setData('courses', [
                                ...form.data.courses,
                                { id: 0, name: '', teacher_ids: [] },
                            ]);
                        }}
                    >
                        Tambah kursus
                    </Button>
                    <Button disabled={form.processing}>
                        Simpan pengaturan
                    </Button>
                </div>
            </form>
        </OrganizationPage>
    );
}
