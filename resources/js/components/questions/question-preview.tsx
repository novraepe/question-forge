import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    essayResponseFormats,
    isMultipleChoice,
    questionTypes,
} from '@/types/question';
import type { QuestionPreview as Preview } from '@/types/question';

function RichContent({ html }: { html: string }) {
    return (
        <div
            className="question-rich-text overflow-x-auto"
            dangerouslySetInnerHTML={{ __html: html }}
        />
    );
}

export function QuestionPreview({
    preview,
    onClose,
}: {
    preview: Preview | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={preview !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            {preview && (
                <DialogContent className="max-h-[85dvh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{preview.name}</DialogTitle>
                        <DialogDescription>
                            {questionTypes[preview.question_type]} · Nilai{' '}
                            {preview.default_mark} · Penalti {preview.penalty}
                        </DialogDescription>
                    </DialogHeader>
                    <RichContent html={preview.question_text} />
                    {isMultipleChoice(preview.question_type) && (
                        <p className="text-sm text-muted-foreground">
                            {preview.config_json.shuffle_answers
                                ? 'Pilihan diacak'
                                : 'Urutan pilihan tetap'}
                        </p>
                    )}
                    {preview.question_type === 'short_answer' && (
                        <p className="text-sm text-muted-foreground">
                            {preview.config_json.case_sensitive
                                ? 'Huruf besar dan kecil dibedakan'
                                : 'Huruf besar dan kecil disamakan'}
                        </p>
                    )}

                    {preview.question_type === 'essay' ? (
                        <div className="space-y-2">
                            <label
                                htmlFor="preview-essay"
                                className="text-sm font-medium"
                            >
                                Jawaban esai
                            </label>
                            <textarea
                                id="preview-essay"
                                rows={Math.min(
                                    preview.config_json.response_field_lines ??
                                        5,
                                    10,
                                )}
                                readOnly
                                className="w-full resize-none rounded-md border bg-muted/35 p-3"
                            />
                            <p className="text-sm text-muted-foreground">
                                {
                                    essayResponseFormats[
                                        preview.config_json.response_format ??
                                            'editor'
                                    ]
                                }{' '}
                                · Penilaian manual ·{' '}
                                {preview.config_json.response_required
                                    ? 'Respons wajib'
                                    : 'Respons opsional'}
                                {preview.config_json.attachments === -1
                                    ? ' · Lampiran tanpa batas'
                                    : preview.config_json.attachments
                                      ? ' · Maksimal ' +
                                        preview.config_json.attachments +
                                        ' lampiran'
                                      : ''}
                            </p>
                            {preview.config_json.grader_info && (
                                <p className="text-sm whitespace-pre-wrap">
                                    {preview.config_json.grader_info}
                                </p>
                            )}
                        </div>
                    ) : (
                        <ol className="space-y-2">
                            {preview.answers.map((answer, index) => (
                                <li
                                    key={index}
                                    className="space-y-1 rounded-md border p-3"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        {isMultipleChoice(
                                            preview.question_type,
                                        ) ? (
                                            <RichContent
                                                html={answer.answer_text}
                                            />
                                        ) : (
                                            <span>
                                                {preview.question_type ===
                                                'true_false'
                                                    ? answer.answer_text ===
                                                      'true'
                                                        ? 'Benar'
                                                        : 'Salah'
                                                    : answer.answer_text}
                                            </span>
                                        )}
                                        <Badge
                                            variant={
                                                Number(answer.fraction) > 0
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {Number(answer.fraction)}%
                                        </Badge>
                                    </div>
                                    {answer.feedback && (
                                        <div className="text-sm text-muted-foreground">
                                            <RichContent
                                                html={answer.feedback}
                                            />
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                    {preview.general_feedback && (
                        <section className="space-y-2 border-t pt-3">
                            <h3 className="text-sm font-semibold">
                                Umpan balik umum
                            </h3>
                            <RichContent html={preview.general_feedback} />
                        </section>
                    )}
                </DialogContent>
            )}
        </Dialog>
    );
}
