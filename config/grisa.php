<?php

return [
    // Batas jam masuk: scan setelah jam ini = "terlambat" (format HH:MM, zona waktu aplikasi).
    'gate_late_time' => env('GATE_LATE_TIME', '07:00'),

    // Alamat GrisaKAD (tujuan setelah ganti password & tombol "Buka GrisaKAD").
    'kad_url' => env('GRISAKAD_URL', 'http://127.0.0.1:3000'),

    // Hari sekolah untuk rekap absensi (ISO: 1=Senin … 7=Minggu). Bawaan Senin–Jumat; env: GATE_SCHOOL_DAYS=1,2,3,4,5,6
    'school_days' => array_map('intval', array_filter(explode(',', (string) env('GATE_SCHOOL_DAYS', '1,2,3,4,5')))),
];
