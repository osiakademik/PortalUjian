<?php

return [
    'sync' => [
        'token' => (string) env('EXAM_SYNC_API_TOKEN', ''),
        'secret' => (string) env('EXAM_SYNC_API_SECRET', ''),
        'timestamp_tolerance' => (int) env('EXAM_SYNC_TIMESTAMP_TOLERANCE', 300),
    ],

    'exam' => [
        'cache_ttl' => (int) env('EXAM_CACHE_TTL', 3600),
        'import_max_questions' => (int) env('EXAM_IMPORT_MAX_QUESTIONS', 200),
        'valid_jenjang' => ['SD', 'SMP', 'SMA', 'Guru'],
        'valid_bidang' => [
            'Matematika',
            'IPA / Sains',
            'IPS',
            'Bahasa Inggris',
            'Bahasa Indonesia',
            'Fisika',
            'Kimia',
            'Biologi',
            'Informatika / Komputer',
        ],
    ],

    'monitoring' => [
        'online_threshold_seconds' => 30,
        'unstable_threshold_seconds' => 90,
        'max_extra_minutes' => 60,
        'poll_interval_seconds' => 15,
    ],
];
