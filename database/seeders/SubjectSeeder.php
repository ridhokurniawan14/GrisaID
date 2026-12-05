<?php

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;

/** Mapel umum SMK (Kurikulum Merdeka). Mapel kejuruan/pilihan tiap jurusan ditambahkan sendiri di menu Mata Pelajaran. Aman diulang. */
class SubjectSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Pendidikan Agama dan Budi Pekerti', 'PAI/PABP'], ['Pendidikan Pancasila', 'PPKn'], ['Bahasa Indonesia', 'B. Indonesia'],
            ['Pendidikan Jasmani, Olahraga, dan Kesehatan', 'PJOK'], ['Sejarah', 'Sejarah'], ['Seni Budaya', 'Seni Budaya'],
            ['Bahasa Inggris', 'B. Inggris'], ['Matematika', 'Matematika'], ['Informatika', 'Informatika'],
            ['Projek Ilmu Pengetahuan Alam dan Sosial', 'IPAS'], ['Dasar-dasar Program Keahlian', 'DPK'], ['Muatan Lokal', 'Mulok'],
            ['Bahasa Jawa', 'B. Jawa'], ['Bimbingan Konseling', 'BK'],
        ] as [$name, $short]) {
            Subject::query()->firstOrCreate(['name' => $name], ['short_name' => $short, 'is_active' => true]);
        }
    }
}
