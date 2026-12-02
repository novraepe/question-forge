import { Plus, Trash2 } from 'lucide-react';
import InputError from '@/components/input-error';
import {
    QuestionField,
    QuestionSelect,
} from '@/components/questions/question-fields';
import { RichTextEditor } from '@/components/questions/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    answerOptionLetter,
    essayResponseFormats,
    isMultipleChoice,
} from '@/types/question';
import type {
    QuestionAnswerInput,
    QuestionConfig,
    QuestionInput,
} from '@/types/question';

const trueFalseOptions = ['Benar', 'Salah'];

export function QuestionAnswers({
    data,
    errors,
    keys,
    setConfig,
    updateAnswer,
    selectCorrect,
    addAnswer,
    removeAnswer,
    onUpload,
}: {
    data: QuestionInput;
    errors: Record<string, string | undefined>;
    keys: number[];
    setConfig: <K extends keyof QuestionConfig>(
        key: K,
        value: QuestionConfig[K],
    ) => void;
    updateAnswer: (index: number, patch: Partial<QuestionAnswerInput>) => void;
    selectCorrect: (index: number) => void;
    addAnswer: () => void;
    removeAnswer: (index: number) => void;
    onUpload: (active: boolean) => void;
}) {
    const type = data.question_type;
    const multiple = isMultipleChoice(type);

    if (type === 'matching') {
        const pairs = data.config.matching_pairs ?? [];

        return (
            <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                <h2 className="font-semibold">Pasangan jawaban</h2>
                <p className="text-sm text-muted-foreground">
                    Isi 3–12 pasangan. Setiap isian pada sisi yang sama harus
                    berbeda.
                </p>
                <InputError message={errors['config.matching_pairs']} />
                {pairs.map((pair, index) => (
                    <div
                        key={index}
                        className="grid items-end gap-2 sm:grid-cols-[1fr_1fr_auto]"
                    >
                        {(['left', 'right'] as const).map((side) => (
                            <QuestionField
                                key={side}
                                label={
                                    side === 'left'
                                        ? `Pernyataan ${index + 1}`
                                        : `Pasangan ${index + 1}`
                                }
                                error={
                                    errors[
                                        `config.matching_pairs.${index}.${side}`
                                    ]
                                }
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        value={pair[side]}
                                        required
                                        maxLength={255}
                                        onChange={(event) =>
                                            setConfig(
                                                'matching_pairs',
                                                pairs.map((entry, position) =>
                                                    position === index
                                                        ? {
                                                              ...entry,
                                                              [side]: event
                                                                  .target.value,
                                                          }
                                                        : entry,
                                                ),
                                            )
                                        }
                                    />
                                )}
                            </QuestionField>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={`Hapus pasangan ${index + 1}`}
                            disabled={pairs.length <= 3}
                            onClick={() =>
                                setConfig(
                                    'matching_pairs',
                                    pairs.filter(
                                        (_, position) => position !== index,
                                    ),
                                )
                            }
                        >
                            <Trash2 aria-hidden />
                        </Button>
                    </div>
                ))}
                <div className="flex flex-wrap items-center gap-4">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={pairs.length >= 12}
                        onClick={() =>
                            setConfig('matching_pairs', [
                                ...pairs,
                                { left: '', right: '' },
                            ])
                        }
                    >
                        <Plus aria-hidden /> Tambah pasangan
                    </Button>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={data.config.shuffle_answers}
                            onChange={(event) =>
                                setConfig(
                                    'shuffle_answers',
                                    event.target.checked,
                                )
                            }
                        />
                        Acak urutan pernyataan
                    </label>
                </div>
            </section>
        );
    }

    if (type === 'essay') {
        return (
            <section className="space-y-4 rounded-xl border p-4 sm:p-5">
                <h2 className="font-semibold">Respons esai</h2>
                <div className="grid gap-4 sm:grid-cols-2">
                    <QuestionField
                        label="Format respons"
                        error={errors['config.response_format']}
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                value={data.config.response_format}
                                onChange={(e) =>
                                    setConfig(
                                        'response_format',
                                        e.target
                                            .value as QuestionConfig['response_format'],
                                    )
                                }
                            >
                                {Object.entries(essayResponseFormats).map(
                                    ([format, name]) => (
                                        <option key={format} value={format}>
                                            {name}
                                        </option>
                                    ),
                                )}
                            </QuestionSelect>
                        )}
                    </QuestionField>
                    <QuestionField
                        label="Respons teks"
                        error={errors['config.response_required']}
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                value={String(data.config.response_required)}
                                onChange={(e) =>
                                    setConfig(
                                        'response_required',
                                        e.target.value === 'true',
                                    )
                                }
                            >
                                <option value="true">Wajib</option>
                                <option value="false">Opsional</option>
                            </QuestionSelect>
                        )}
                    </QuestionField>
                    <QuestionField
                        label="Baris respons"
                        error={errors['config.response_field_lines']}
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                value={data.config.response_field_lines}
                                onChange={(e) =>
                                    setConfig(
                                        'response_field_lines',
                                        Number(e.target.value),
                                    )
                                }
                            >
                                {[5, 10, 15, 20, 25, 30, 35, 40].map(
                                    (lines) => (
                                        <option key={lines} value={lines}>
                                            {lines}
                                        </option>
                                    ),
                                )}
                            </QuestionSelect>
                        )}
                    </QuestionField>
                    <QuestionField
                        label="Jumlah lampiran"
                        error={errors['config.attachments']}
                    >
                        {(id) => (
                            <QuestionSelect
                                id={id}
                                value={data.config.attachments}
                                onChange={(e) =>
                                    setConfig(
                                        'attachments',
                                        Number(e.target.value),
                                    )
                                }
                            >
                                <option value={0}>Tanpa lampiran</option>
                                {[1, 2, 3].map((number) => (
                                    <option key={number} value={number}>
                                        {number}
                                    </option>
                                ))}
                                <option value={-1}>Tanpa batas</option>
                            </QuestionSelect>
                        )}
                    </QuestionField>
                </div>
                <QuestionField
                    label="Panduan penilaian manual"
                    error={errors['config.grader_info']}
                >
                    {(id) => (
                        <textarea
                            id={id}
                            rows={3}
                            maxLength={5000}
                            value={data.config.grader_info ?? ''}
                            onChange={(e) =>
                                setConfig('grader_info', e.target.value || null)
                            }
                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                        />
                    )}
                </QuestionField>
            </section>
        );
    }

    return (
        <section className="space-y-4 rounded-xl border p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h2 className="font-semibold">Jawaban</h2>
                    {type === 'multiple_choice_multiple' && (
                        <p className="text-sm text-muted-foreground">
                            Bagi total 100% ke minimal dua pilihan benar.
                            Pilihan salah dapat bernilai 0% atau negatif.
                        </p>
                    )}
                </div>
                {type !== 'true_false' && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={data.answers.length >= 12}
                        onClick={addAnswer}
                    >
                        <Plus aria-hidden /> Tambah{' '}
                        {multiple ? 'pilihan' : 'jawaban'}
                    </Button>
                )}
            </div>

            {multiple && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.config.shuffle_answers}
                        onChange={(e) =>
                            setConfig('shuffle_answers', e.target.checked)
                        }
                    />
                    Acak urutan pilihan
                </label>
            )}
            {type === 'short_answer' && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.config.case_sensitive}
                        onChange={(e) =>
                            setConfig('case_sensitive', e.target.checked)
                        }
                    />
                    Bedakan huruf besar dan kecil
                </label>
            )}

            {data.answers.map((answer, index) => {
                const label =
                    type === 'true_false'
                        ? trueFalseOptions[index]
                        : multiple
                          ? `Pilihan ${answerOptionLetter(index)}`
                          : `Jawaban ${index + 1}`;
                const field = 'answers.' + index + '.';

                return (
                    <article
                        key={keys[index]}
                        className="space-y-4 rounded-lg border bg-card p-3 sm:p-4"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h3 className="text-sm font-medium">{label}</h3>
                            {type === 'multiple_choice_single' ||
                            type === 'true_false' ? (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="correct-answer"
                                        aria-label={
                                            'Jadikan ' +
                                            label +
                                            ' kunci jawaban'
                                        }
                                        checked={
                                            type === 'true_false'
                                                ? data.config.correct_answer ===
                                                  (index === 0)
                                                : Number(answer.fraction) ===
                                                  100
                                        }
                                        onChange={() =>
                                            type === 'true_false'
                                                ? setConfig(
                                                      'correct_answer',
                                                      index === 0,
                                                  )
                                                : selectCorrect(index)
                                        }
                                    />
                                    Kunci 100%
                                </label>
                            ) : (
                                <div className="w-36">
                                    <QuestionField
                                        label="Bobot (%)"
                                        error={errors[field + 'fraction']}
                                    >
                                        {(id) => (
                                            <Input
                                                id={id}
                                                type="number"
                                                step="0.00001"
                                                min={multiple ? -100 : 0}
                                                max={100}
                                                value={answer.fraction}
                                                onChange={(e) =>
                                                    updateAnswer(index, {
                                                        fraction:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        )}
                                    </QuestionField>
                                </div>
                            )}
                            {type !== 'true_false' && (
                                <Button
                                    type="button"
                                    size="icon"
                                    className="size-8"
                                    variant="ghost"
                                    aria-label={'Hapus ' + label}
                                    title={'Hapus ' + label}
                                    disabled={
                                        data.answers.length <=
                                        (multiple ? 2 : 1)
                                    }
                                    onClick={() => removeAnswer(index)}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </div>
                        {multiple && (
                            <RichTextEditor
                                compact
                                label={'Teks ' + label.toLowerCase()}
                                value={answer.answer_json}
                                onUpload={onUpload}
                                error={errors[field + 'answer_json']}
                                onChange={(answer_json) =>
                                    updateAnswer(index, { answer_json })
                                }
                            />
                        )}
                        {type === 'short_answer' && (
                            <QuestionField
                                label="Teks jawaban"
                                error={errors[field + 'answer_text']}
                            >
                                {(id) => (
                                    <Input
                                        id={id}
                                        maxLength={255}
                                        value={answer.answer_text}
                                        onChange={(e) =>
                                            updateAnswer(index, {
                                                answer_text: e.target.value,
                                            })
                                        }
                                    />
                                )}
                            </QuestionField>
                        )}
                        <details
                            open={
                                errors[field + 'feedback_json']
                                    ? true
                                    : undefined
                            }
                        >
                            <summary className="cursor-pointer text-sm text-muted-foreground">
                                Umpan balik {label.toLowerCase()}
                            </summary>
                            <div className="pt-3">
                                <RichTextEditor
                                    compact
                                    label={'Umpan balik ' + label.toLowerCase()}
                                    value={answer.feedback_json}
                                    onUpload={onUpload}
                                    error={errors[field + 'feedback_json']}
                                    onChange={(feedback_json) =>
                                        updateAnswer(index, { feedback_json })
                                    }
                                />
                            </div>
                        </details>
                    </article>
                );
            })}
        </section>
    );
}
