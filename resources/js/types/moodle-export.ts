export const exportModes = {
    selection: 'Soal dipilih',
    filter: 'Hasil filter',
    category: 'Kategori dan subkategori',
};

export const exportStatuses = {
    queued: 'Dalam antrean',
    processing: 'Sedang diproses',
    completed: 'Siap diunduh',
    completed_with_warnings: 'Siap diunduh dengan catatan',
    failed: 'Gagal',
    expired: 'Berkas kedaluwarsa',
};

export type ExportStatus = keyof typeof exportStatuses;

export type ExportSummary = {
    id: string;
    format: 'moodle_xml' | 'moodle_mbz';
    mode: keyof typeof exportModes;
    status: ExportStatus;
    question_count: number;
    created_at: string;
    expires_at: string | null;
};

export type MoodleCourse = { id: number; name: string };

export type ExportIssue = {
    question_id: string | null;
    name: string | null;
    field: string;
    message: string;
};
