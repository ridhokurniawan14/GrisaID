<?php

return [
    // Batas jam masuk: scan setelah jam ini = "terlambat" (format HH:MM, zona waktu aplikasi).
    'gate_late_time' => env('GATE_LATE_TIME', '07:00'),

    // Alamat GrisaKAD (tujuan setelah ganti password & tombol "Buka GrisaKAD").
    'kad_url' => env('GRISAKAD_URL', 'http://127.0.0.1:3000'),

    // Hari sekolah untuk rekap absensi (ISO: 1=Senin … 7=Minggu). Bawaan Senin–Jumat; env: GATE_SCHOOL_DAYS=1,2,3,4,5,6
    'school_days' => array_map('intval', array_filter(explode(',', (string) env('GATE_SCHOOL_DAYS', '1,2,3,4,5')))),

    // Peringatan alpa berturut-turut: berapa hari alpa beruntun sebelum wali kelas & BK diberi tahu.
    'absence_alert_days' => (int) env('ABSENCE_ALERT_DAYS', 3),

    // Nama peran (Spatie) guru BK: melihat peringatan alpa seluruh kelas.
    'bk_role' => 'guru_bk',

    // Jurnal guru: berapa hari ke belakang masih boleh diisi / diperbaiki.
    'journal_backfill_days' => (int) env('JOURNAL_BACKFILL_DAYS', 7),

    'review_min_responses' => (int) env('REVIEW_MIN_RESPONSES', 1),

    'pg_bin' => env('PG_BIN_PATH'),
];
