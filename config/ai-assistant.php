<?php

return [
    'provider' => env('AI_DEFAULT_PROVIDER', 'openai'),
    'model' => env('AI_DEFAULT_MODEL'),
    'reference_pdftotext' => env('AI_REFERENCE_PDFTOTEXT', '/usr/bin/pdftotext'),
    'key' => env('AI_API_KEY'),
    'base_url' => env('AI_API_BASE_URL'),
    'daily_organization_jobs' => (int) env('AI_DAILY_ORGANIZATION_JOBS', 50),
    'daily_user_jobs' => (int) env('AI_DAILY_USER_JOBS', 15),
    'retention_days' => (int) env('AI_PAYLOAD_RETENTION_DAYS', 30),
    'allowed_origins' => array_map(trim(...), explode(',', (string) env('AI_SETTINGS_ALLOWED_ORIGINS', ''))),
];
