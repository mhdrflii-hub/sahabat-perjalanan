<?php

return [
    'hold_hours' => (int) env('BOOKING_HOLD_HOURS', 24),

    // Batas booking publik yang masih menahan tanggal per nomor WhatsApp,
    // supaya satu nomor tidak menahan armada secara massal.
    'max_active_holds_per_whatsapp' => max(1, (int) env('BOOKING_MAX_ACTIVE_HOLDS_PER_WHATSAPP', 3)),
];
