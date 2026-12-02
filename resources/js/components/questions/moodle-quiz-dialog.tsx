import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { useOrganization } from '@/components/organizations/organization-page';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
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
import { storePackage } from '@/routes/organizations/exports';
import type { MoodleCourse } from '@/types/moodle-export';

type QuizQuestion = {
    id: string;
    name: string;
    default_mark: string;
    version: number;
};
type FilteredQuestions = { questions: QuizQuestion[]; overLimit: boolean };
const marks = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 5 });

export function MoodleQuizDialog({
    courses,
    questions: initialQuestions,
}: {
    courses: MoodleCourse[];
    questions?: QuizQuestion[];
}) {
    const organization = useOrganization();
    const [open, setOpen] = useState(false);
    const [questions, setQuestions] = useState<QuizQuestion[]>([]);
    const [questionMarks, setQuestionMarks] = useState<Record<string, string>>(
        {},
    );
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string>();
    const filtered = initialQuestions === undefined;
    const form = useForm({
        request_key: '',
        course_id: '',
        title: '',
        maximum_grade: '100',
        question_ids: [] as string[],
        question_versions: [] as number[],
        question_marks: [] as string[],
    });
    const selectedIds = new Set(form.data.question_ids);
    const selected = questions.filter(({ id }) => selectedIds.has(id));
    const markFor = (question: QuizQuestion) =>
        questionMarks[question.id] ?? String(Number(question.default_mark));
    const total = selected.reduce(
        (sum, question) => sum + Math.round(Number(markFor(question)) * 100000),
        0,
    );

    function changeOpen(value: boolean) {
        if (form.processing) {
            return;
        }
        if (value) {
            const key = Array.from(
                crypto.getRandomValues(new Uint8Array(16)),
                (byte) => byte.toString(16).padStart(2, '0'),
            ).join('');
            form.setData({
                ...form.data,
                request_key: key,
                question_ids: initialQuestions?.map(({ id }) => id) ?? [],
            });
            setQuestions(initialQuestions ?? []);
            setQuestionMarks({});
            setLoadError(undefined);
            form.clearErrors();
            if (filtered) {
                setLoading(true);
                router.reload({
                    only: ['moodleQuizQuestions'],
                    onSuccess: ({ props }) => {
                        const result = props.moodleQuizQuestions as
                            | FilteredQuestions
                            | undefined;
                        if (!result || result.overLimit) {
                            setLoadError(
                                result?.overLimit
                                    ? 'Hasil filter lebih dari 200 soal. Persempit filter sebelum membuat paket.'
                                    : 'Pilihan soal gagal dimuat.',
                            );
                            return;
                        }
                        setQuestions(result.questions);
                        form.setData(
                            'question_ids',
                            result.questions.map(({ id }) => id),
                        );
                    },
                    onFinish: () => setLoading(false),
                });
            }
        }
        setOpen(value);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (loading || selected.length === 0) {
            return;
        }
        form.transform((data) => ({
            ...data,
            question_ids: selected.map(({ id }) => id),
            question_versions: selected.map(({ version }) => version),
            question_marks: selected.map(markFor),
        }));
        form.submit(storePackage(organization.id));
    }

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    {filtered
                        ? 'Paket kuis dari hasil filter'
                        : 'Buat paket kuis Moodle'}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Buat paket kuis Moodle</DialogTitle>
                    <DialogDescription>
                        Pulihkan paket di Moodle untuk membuat kuis yang
                        tersembunyi dari siswa.
                    </DialogDescription>
                </DialogHeader>
                <form className="space-y-4" onSubmit={submit}>
                    <QuestionField
                        label="Kursus tujuan"
                        error={form.errors.course_id}
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                required
                                value={form.data.course_id}
                                onChange={(event) =>
                                    form.setData(
                                        'course_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Pilih kursus Moodle</option>
                                {courses.map((course) => (
                                    <option key={course.id} value={course.id}>
                                        {course.name}
                                    </option>
                                ))}
                            </QuestionSelect>
                        )}
                    </QuestionField>
                    <QuestionField label="Judul kuis" error={form.errors.title}>
                        {(id) => (
                            <Input
                                id={id}
                                required
                                maxLength={255}
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                            />
                        )}
                    </QuestionField>
                    <QuestionField
                        label="Nilai maksimum kuis"
                        error={form.errors.maximum_grade}
                    >
                        {(id) => (
                            <Input
                                id={id}
                                type="number"
                                required
                                min="0.00001"
                                max="99999"
                                step="0.00001"
                                value={form.data.maximum_grade}
                                onChange={(event) =>
                                    form.setData(
                                        'maximum_grade',
                                        event.target.value,
                                    )
                                }
                            />
                        )}
                    </QuestionField>
                    <div className="space-y-2 text-sm">
                        {loading ? (
                            <p>Memuat soal…</p>
                        ) : (
                            <p aria-live="polite">
                                {selected.length} soal · Total bobot{' '}
                                {marks.format(total / 100000)}
                            </p>
                        )}
                        <InputError message={loadError} />
                        {questions.length > 0 && (
                            <p className="text-muted-foreground">
                                Atur bobot tiap soal untuk paket kuis ini.
                            </p>
                        )}
                        <ol className="max-h-56 divide-y overflow-y-auto rounded-md border px-3">
                            {questions.map((question) => (
                                <li
                                    key={question.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <label className="flex min-w-0 items-start gap-2 break-words">
                                        {filtered && (
                                            <input
                                                type="checkbox"
                                                className="mt-1"
                                                checked={selectedIds.has(
                                                    question.id,
                                                )}
                                                disabled={form.processing}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'question_ids',
                                                        event.target.checked
                                                            ? [
                                                                  ...form.data
                                                                      .question_ids,
                                                                  question.id,
                                                              ]
                                                            : form.data.question_ids.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      question.id,
                                                              ),
                                                    )
                                                }
                                            />
                                        )}
                                        {question.name}
                                    </label>
                                    <Input
                                        aria-label={`Bobot soal ${question.name}`}
                                        className="h-8 w-24 shrink-0 tabular-nums"
                                        type="number"
                                        inputMode="decimal"
                                        min="0.00001"
                                        max="99999"
                                        step="0.00001"
                                        required
                                        disabled={
                                            !selectedIds.has(question.id) ||
                                            form.processing
                                        }
                                        value={markFor(question)}
                                        onChange={(event) => {
                                            const value = event.target.value;
                                            setQuestionMarks((previous) => ({
                                                ...previous,
                                                [question.id]: value,
                                            }));
                                        }}
                                    />
                                </li>
                            ))}
                        </ol>
                    </div>
                    <InputError
                        message={
                            form.errors.question_ids ??
                            form.errors.request_key ??
                            Object.values(form.errors)[0]
                        }
                    />
                    <DialogFooter>
                        <Button
                            disabled={
                                form.processing ||
                                loading ||
                                selected.length === 0
                            }
                        >
                            {form.processing
                                ? 'Menyiapkan…'
                                : 'Buat paket .mbz'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
