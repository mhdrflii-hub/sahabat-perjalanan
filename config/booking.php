<?php

return [
    'hold_hours' => (int) env('BOOKING_HOLD_HOURS', 24),

    // Batas booking publik yang masih menahan tanggal per nomor WhatsApp,
    // supaya satu nomor tidak menahan armada secara massal.
    'max_active_holds_per_whatsapp' => max(1, (int) env('BOOKING_MAX_ACTIVE_HOLDS_PER_WHATSAPP', 3)),

    // Batas global booking publik yang masih menunggu tinjauan admin.
    // Ini mitigasi spam nomor palsu tanpa captcha: armada tidak bisa
    // ditahan tanpa batas oleh banyak nomor berbeda. Admin dapat
    // menaikkan nilainya lewat environment bila antrean sah memang
    // lebih besar; booking yang sudah terkonfirmasi tidak dihitung.
    'max_active_public_holds' => max(1, (int) env('BOOKING_MAX_ACTIVE_PUBLIC_HOLDS', 30)),

    // Lama menunggu lock pembuatan booking sebelum menjawab 429 ramah.
    'lock_wait_seconds' => max(0, (int) env('BOOKING_LOCK_WAIT_SECONDS', 5)),
];
