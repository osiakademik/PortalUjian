<?php

return [
    'sync' => [
        'token' => (string) env('EXAM_SYNC_API_TOKEN', ''),
        'secret' => (string) env('EXAM_SYNC_API_SECRET', ''),
        'timestamp_tolerance' => (int) env('EXAM_SYNC_TIMESTAMP_TOLERANCE', 300),
    ],

    'exam' => [
        'cache_ttl' => (int) env('EXAM_CACHE_TTL', 3600),
    ],
];
