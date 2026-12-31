<?php

return [

    'slow_moving_days' => 90,

    'near_expiry_days' => 30,

    'dashboard_cache_ttl' => (int) env('DASHBOARD_CACHE_TTL', 45),

    'pdf_max_rows' => (int) env('REPORT_PDF_MAX_ROWS', 1000),
];
