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
        'online_threshold_seconds' => (int) env('MONITORING_ONLINE_THRESHOLD', 30),
        'unstable_threshold_seconds' => (int) env('MONITORING_UNSTABLE_THRESHOLD', 90),
        'heartbeat_throttle_seconds' => (int) env('MONITORING_HEARTBEAT_THROTTLE', 15),
        'max_extra_minutes' => (int) env('MONITORING_MAX_EXTRA_MINUTES', 60),
        'poll_interval_seconds' => (int) env('MONITORING_POLL_INTERVAL', 15),
    ],
];
