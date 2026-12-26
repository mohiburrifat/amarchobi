<?php

return [
    'python' => env('PYTHON_PATH'),
    'google_key' => env('GOOGLE_API_KEY'),
    'version' => '1.1.0',
    // 0 means no limit
    'photo_limit' => (int) env('PHOTO_LIMIT', 0),
    'file_limit_mb' => (int) env('FILE_LIMIT_MB', 0),
    // Uploads stop while there is still this much room, so a full disk cannot take MySQL down
    'keep_free_mb' => (int) env('KEEP_FREE_MB', 2048),
    'keep_hours' => (int) env('KEEP_HOURS', 24),
    'keep_visits_days' => (int) env('KEEP_VISITS_DAYS', 90),
    'ip_lookup' => (bool) env('IP_LOOKUP', true),
    'proxies' => env('TRUSTED_PROXIES'),
    'max_pixels' => 250_000_000,
    // Sum of hand-marked area allowed on one photo, as a share of the frame
    'max_marked' => 0.22,
];
