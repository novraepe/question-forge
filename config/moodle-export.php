<?php

return [
    'disk' => env('MOODLE_EXPORT_DISK', 'local'),
    'retention_days' => (int) env('EXPORT_ARTIFACT_RETENTION_DAYS', 14),
    'quiz_packages' => env('MOODLE_QUIZ_PACKAGES', false),
    'builder_branch' => (string) env('MOODLE_BUILDER_BRANCH', '501'),
    'builder_config' => env('MOODLE_BUILDER_CONFIG'),
    'builder_php' => env('MOODLE_BUILDER_PHP', PHP_BINARY),
];
