export const importStatuses = {
    queued: 'Dalam antrean',
    processing: 'Sedang diproses',
    preview_ready: 'Siap diperiksa',
    completed: 'Selesai',
    completed_with_warnings: 'Selesai dengan catatan',
    failed: 'Gagal',
    cancelled: 'Dibatalkan',
};

export type ImportStatus = keyof typeof importStatuses;

export type ImportBatchSummary = {
    id: string;
    original_filename: string;
    file_type: 'rtf' | 'docx';
    status: ImportStatus;
    total_questions: number;
};

export const itemStatuses = {
    parsed: 'Siap dikonfirmasi',
    needs_review: 'Perlu diperiksa',
    invalid: 'Perlu dikoreksi',
    confirmed: 'Tersimpan sebagai draf',
    rejected: 'Ditolak',
};

export const answerKeyStatuses = {
    found: 'Kunci ditemukan',
    missing: 'Kunci hilang',
    ambiguous: 'Kunci ambigu',
    not_applicable: 'Tanpa kunci',
};
