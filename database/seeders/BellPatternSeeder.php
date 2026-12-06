<?php

namespace Database\Seeders;

use App\Models\BellPattern;
use Illuminate\Database\Seeder;

/**
 * Pola jam pelajaran SMK PGRI 1 Giri (dari jadwal aSc 2026/2027).
 * Senin–Kamis: 11 jam (06.45–15.30) dengan 2 istirahat. Jumat: 6 jam (06.45–11.30) dengan 1 istirahat.
 * Aman diulang: pola yang namanya sudah ada tidak diubah.
 */
class BellPatternSeeder extends Seeder
{
    public function run(): void
    {
        $patterns = [
            'Senin–Kamis' => [[1, 2, 3, 4], [
                ['Jam ke-1', '06:45', '07:30'], ['Jam ke-2', '07:30', '08:15'], ['Jam ke-3', '08:15', '09:00'], ['Jam ke-4', '09:00', '09:45'],
                ['Istirahat 1', '09:45', '10:00', true],
                ['Jam ke-5', '10:00', '10:45'], ['Jam ke-6', '10:45', '11:30'],
                ['Istirahat 2', '11:30', '11:45', true],
                ['Jam ke-7', '11:45', '12:30'], ['Jam ke-8', '12:30', '13:15'], ['Jam ke-9', '13:15', '14:00'], ['Jam ke-10', '14:00', '14:45'], ['Jam ke-11', '14:45', '15:30'],
            ]],
            'Jumat' => [[5], [
                ['Jam ke-1', '06:45', '07:30'], ['Jam ke-2', '07:30', '08:15'], ['Jam ke-3', '08:15', '09:00'], ['Jam ke-4', '09:00', '09:45'],
                ['Istirahat 1', '09:45', '10:00', true],
                ['Jam ke-5', '10:00', '10:45'], ['Jam ke-6', '10:45', '11:30'],
            ]],
        ];

        foreach ($patterns as $name => [$days, $rows]) {
            if (BellPattern::query()->where('name', $name)->exists()) {
                continue;
            }

            $pattern = BellPattern::query()->create(['name' => $name, 'days' => $days]);

            foreach ($rows as $i => $r) {
                $pattern->periods()->create([
                    'sort' => $i + 1, 'label' => $r[0], 'start_time' => $r[1].':00', 'end_time' => $r[2].':00', 'is_break' => (bool) ($r[3] ?? false),
                ]);
            }
        }
    }
}
