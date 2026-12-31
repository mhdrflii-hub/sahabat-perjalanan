<?php

return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    'subject' => env('VAPID_SUBJECT'),
    // Push dikirim sync setelah response: batasi total perangkat dan
    // anggaran waktu agar endpoint lambat tidak menahan proses lama.
    'max_total_subscriptions' => max(1, min(100, (int) env('WEBPUSH_MAX_TOTAL_SUBSCRIPTIONS', 30))),
    'time_budget_seconds' => max(1, min(30, (int) env('WEBPUSH_TIME_BUDGET_SECONDS', 8))),
    'max_test_subscriptions' => max(1, min(10, (int) env('WEBPUSH_MAX_TEST_SUBSCRIPTIONS', 3))),
];
