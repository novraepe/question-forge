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
