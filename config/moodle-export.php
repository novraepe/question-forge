<?php

return [
    'disk' => env('MOODLE_EXPORT_DISK', 'local'),
    'retention_days' => (int) env('EXPORT_ARTIFACT_RETENTION_DAYS', 14),
];
