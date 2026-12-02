<?php

namespace Database\Seeders;

use App\Models\AcademicEvent;
use Illuminate\Database\Seeder;

/**
 * Libur nasional & cuti bersama untuk Tahun Ajaran 2026/2027 (1 Juli 2026 – 30 Juni 2027).
 * Sumber: SKB 3 Menteri (Menag, Menaker, MenPAN-RB) libur 2026 dan libur 2027 (terbit 15 September 2026).
 * Tanggal hari raya Hijriah dapat disesuaikan Menteri Agama — periksa lagi di Kalender Akademik bila ada pengumuman baru.
 * Agenda khusus sekolah (ujian, PTS/PAS, rapor, libur semester) diisi/impor sendiri. Aman dijalankan berulang.
 *
 *   php artisan db:seed --class=AcademicEventSeeder
 */
class AcademicEventSeeder extends Seeder
{
    /** @return list<array{string, string, ?string}> [judul, mulai, sampai(null = sama)] */
    public static function rows(): array
    {
        return [
            // 2026 (Juli–Desember)
            ['Hari Kemerdekaan Republik Indonesia', '2026-08-17', null],
            ['Maulid Nabi Muhammad SAW', '2026-08-25', null],
            ['Cuti Bersama Natal', '2026-12-24', null],
            ['Hari Raya Natal', '2026-12-25', null],
            // 2027 (Januari–Juni)
            ['Tahun Baru 2027 Masehi', '2027-01-01', null],
            ['Isra Mikraj Nabi Muhammad SAW', '2027-01-05', null],
            ['Cuti Bersama Tahun Baru Imlek 2578', '2027-02-05', null],
            ['Tahun Baru Imlek 2578 Kongzili', '2027-02-06', null],
            ['Hari Suci Nyepi (Tahun Baru Saka 1949)', '2027-03-08', null],
            ['Cuti Bersama Idulfitri 1448 H', '2027-03-09', null],
            ['Hari Raya Idulfitri 1448 H', '2027-03-10', '2027-03-11'],
            ['Cuti Bersama Idulfitri 1448 H', '2027-03-12', null],
            ['Cuti Bersama Idulfitri 1448 H', '2027-03-15', null],
            ['Cuti Bersama Wafat Yesus Kristus', '2027-03-25', null],
            ['Wafat Yesus Kristus (Jumat Agung)', '2027-03-26', null],
            ['Hari Kebangkitan Yesus Kristus (Paskah)', '2027-03-28', null],
            ['Hari Buruh Internasional', '2027-05-01', null],
            ['Kenaikan Yesus Kristus', '2027-05-06', null],
            ['Hari Raya Iduladha 1448 H', '2027-05-17', null],
            ['Cuti Bersama Iduladha 1448 H', '2027-05-18', null],
            ['Cuti Bersama Waisak 2571 BE', '2027-05-19', null],
            ['Hari Raya Waisak 2571 BE', '2027-05-20', null],
            ['Hari Lahir Pancasila', '2027-06-01', null],
            ['Tahun Baru Islam 1 Muharam 1449 H', '2027-06-06', null],
        ];
    }

    /** @return int jumlah agenda baru */
    public function run(): int
    {
        $new = 0;

        foreach (self::rows() as [$title, $start, $end]) {
            $event = AcademicEvent::query()->firstOrCreate(
                ['title' => $title, 'start_date' => $start, 'end_date' => $end ?? $start],
                ['type' => 'libur_nasional', 'is_holiday' => true, 'description' => 'SKB 3 Menteri'],
            );

            $new += $event->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }
}
