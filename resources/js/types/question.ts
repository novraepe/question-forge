import type { JSONContent } from '@tiptap/react';

export const questionTypes = {
    multiple_choice_single: 'Pilihan ganda tunggal',
    multiple_choice_multiple: 'Pilihan ganda jamak',
    true_false: 'Benar / salah',
    short_answer: 'Jawaban singkat',
    essay: 'Esai',
    matching: 'Menjodohkan',
};

export const essayResponseFormats = {
    editor: 'Editor teks kaya',
    editorfilepicker: 'Editor dengan pemilih file',
    plain: 'Teks biasa',
    monospaced: 'Teks monospace',
};

export type QuestionType = keyof typeof questionTypes;

export function isMultipleChoice(type: QuestionType) {
    return (
        type === 'multiple_choice_single' || type === 'multiple_choice_multiple'
    );
}

export function answerOptionLetter(index: number): string {
    return String.fromCharCode(65 + index);
}

export type QuestionConfig = {
    shuffle_answers: boolean;
    correct_answer: boolean | null;
    case_sensitive: boolean;
    response_format: keyof typeof essayResponseFormats;
    response_required: boolean;
    response_field_lines: number;
    attachments: number;
    grader_info: string | null;
    matching_pairs?: { left: string; right: string }[];
};

export type QuestionAnswerInput = {
    answer_text: string;
    answer_json: JSONContent | null;
    fraction: string;
    feedback_json: JSONContent | null;
};

export type QuestionInput = {
    name: string;
    question_type: QuestionType;
    subject_id: string | null;
    category_id: string | null;
    content_json: JSONContent;
    general_feedback_json: JSONContent | null;
    default_mark: string;
    penalty: string;
    difficulty: string | null;
    bloom_level: string | null;
    version: number | null;
    config: QuestionConfig;
    answers: QuestionAnswerInput[];
};

export type QuestionDraft = Omit<QuestionInput, 'config'> & {
    id: string;
    config: Partial<QuestionConfig>;
};

export type QuestionPreview = {
    name: string;
    question_type: QuestionType;
    question_text: string;
    general_feedback: string | null;
    default_mark: string;
    penalty: string;
    config_json: Partial<QuestionConfig>;
    answers: {
        answer_text: string;
        fraction: string | number;
        feedback: string | null;
    }[];
};

export const questionStatuses = {
    draft: 'Draf',
    submitted: 'Diajukan',
    in_review: 'Dalam review',
    revision_requested: 'Perlu revisi',
    approved: 'Disetujui',
    archived: 'Diarsipkan',
};

export const questionActions = {
    category: 'Pindahkan kategori',
    subject: 'Ubah mata pelajaran',
    tag: 'Tambahkan tag',
    submit: 'Ajukan review',
    approve_direct: 'Setujui langsung',
    archive: 'Arsipkan',
    restore: 'Kembalikan ke draf',
};

export type QuestionStatus = keyof typeof questionStatuses;
export type QuestionAction = keyof typeof questionActions;
export type QuestionOption = { id: string | number; name: string };
