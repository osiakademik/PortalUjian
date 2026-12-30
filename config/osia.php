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
        'ping_interval_seconds' => 25,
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

    // Urutan tie-break peringkat adalah keputusan penyelenggara dan dapat diubah sesuai kebutuhan.
    'ranking' => [
        'tie_break' => ['score_desc', 'correct_desc', 'duration_asc', 'submitted_at_asc'],
    ],

    // Daftar predikat opsional, contoh: [['label' => 'Emas', 'max_rank' => 3], ...]. Kosong = kolom tidak tampil.
    'awards' => [],

    'health' => [
        'max_pending_jobs' => 100,
    ],

    'monitoring' => [
        'online_threshold_seconds' => 30,
        'unstable_threshold_seconds' => 90,
        'max_extra_minutes' => 60,
        'poll_interval_seconds' => 15,
    ],
];
