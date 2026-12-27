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
        'valid_jenjang' => ['SD', 'SMP', 'SMA'],
        'valid_bidang' => [
            'Matematika',
            'Fisika',
            'Kimia',
            'Biologi',
            'Informatika',
            'Astronomi',
            'Ekonomi',
            'Geografi',
            'Kebumian',
            'IPA',
            'IPS',
            'Bahasa Inggris',
        ],
    ],
];
