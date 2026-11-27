<?php

return [
    'disk' => env('DOCUMENT_IMPORT_DISK', 'local'),
    'max_upload_mb' => (int) env('DOCUMENT_MAX_UPLOAD_MB', 25),
    'retention_days' => (int) env('IMPORT_SOURCE_RETENTION_DAYS', 30),
    'ai' => [
        'url' => env('DOCUMENT_IMPORT_AI_URL'),
        'key' => env('DOCUMENT_IMPORT_AI_KEY'),
        'model' => env('DOCUMENT_IMPORT_AI_MODEL'),
    ],
];
