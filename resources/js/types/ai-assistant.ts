export const aiTasks = {
    generate: 'Buat soal',
    rewrite: 'Perjelas redaksi',
    distractors: 'Buat pengecoh',
    feedback: 'Buat pembahasan dan umpan balik',
    bloom: 'Klasifikasi taksonomi Bloom',
    analyze: 'Analisis kualitas soal',
};

export const aiStatuses = {
    queued: 'Dalam antrean',
    processing: 'Sedang diproses',
    completed: 'Siap ditinjau',
    completed_with_warnings: 'Sebagian soal siap',
    cancelled: 'Dibatalkan',
    failed: 'Gagal',
    expired: 'Hasil telah kedaluwarsa',
};

export const aiProviders: Record<string, string> = {
    openai: 'OpenAI',
    anthropic: 'Anthropic',
    openai_compatible: 'OpenAI-compatible',
};

export type AiTask = keyof typeof aiTasks;
export type AiStatus = keyof typeof aiStatuses;
import type { QuestionType } from '@/types/question';

export const aiDifficulties = {
    easy: 'Mudah',
    medium: 'Sedang',
    hard: 'Sulit',
};

export const aiCognitiveLevels = { lots: 'LOTS (C1–C3)', hots: 'HOTS (C4–C6)' };

export type AiCompositionRow = {
    question_type: QuestionType;
    difficulty: keyof typeof aiDifficulties;
    cognitive_level: keyof typeof aiCognitiveLevels;
    count: number;
    option_count?: number;
    topic_id?: number;
    topic?: string | null;
};

export type AiModelChoice = {
    connection_id: string;
    name: string;
    provider: string;
    model: string;
};

export function aiModelChoiceValue(connectionId: string, model: string) {
    return JSON.stringify([connectionId, model]);
}
