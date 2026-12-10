<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Menghapus data uji/operasional GrisaID agar mulai bersih sebelum dipakai sungguhan.
 * Data induk (siswa, guru, kelas, tahun ajaran, jadwal, beban mengajar, pengguna, peran, pengaturan,
 * jenis poin, tingkat SP, kategori laporan, pertanyaan & periode ulasan) TIDAK pernah disentuh.
 */
class DataReset
{
    /** key => [label, tabel akar (anak ikut terhapus lewat FK cascade), folder berkas privat yang dihapus] */
    private const GROUPS = [
        'laporan' => ['Laporan siswa ke BK + lampiran foto', ['incident_reports'], ['reports']],
        'poin' => ['Poin pelanggaran & surat SP (jenis poin dan tingkat SP tetap)', ['discipline_records', 'discipline_letters'], []],
        'piket' => ['Penugasan piket gerbang', ['gate_duties'], []],
        'gerbang' => ['Absensi gerbang & peringatan alpa berturut-turut', ['gate_attendances', 'absence_alerts'], []],
        'jurnal' => ['Jurnal mengajar guru', ['journal_absences', 'teaching_journals'], []],
        'ulasan' => ['Hasil ulasan guru (pertanyaan dan periode tetap)', ['teacher_reviews', 'teacher_review_answers', 'teacher_review_submissions'], []],
        'perbaikan' => ['Pengajuan perbaikan data siswa', ['data_correction_requests'], []],
        'log' => ['Log aktivitas & notifikasi di aplikasi', ['activity_log', 'notifications'], []],
    ];

    /** Tabel yang tidak boleh terhapus apa pun yang terjadi. */
    private const PROTECTED = [
        'users', 'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'students', 'teachers', 'student_enrollments', 'student_guardians', 'student_photos',
        'academic_years', 'semesters', 'classrooms', 'subjects', 'teaching_assignments', 'schedule_entries', 'homeroom_assignments', 'school_settings', 'institution_settings', 'migrations',
        'oauth_clients', 'oauth_access_tokens', 'oauth_refresh_tokens', 'oauth_auth_codes', 'discipline_types', 'discipline_levels', 'report_categories', 'teacher_review_questions', 'teacher_review_periods',
    ];

    /** @return array<string, string> key => label */
    public function groups(): array
    {
        return array_map(fn (array $g): string => $g[0], self::GROUPS);
    }

    /** @param list<string> $keys @return list<array{table: string, rows: int}> */
    public function plan(array $keys): array
    {
        $out = [];

        foreach ($keys as $k) {
            if (! isset(self::GROUPS[$k])) {
                throw new RuntimeException('Pilihan reset tidak dikenal.');
            }

            foreach (self::GROUPS[$k][1] as $t) {
                if (in_array($t, self::PROTECTED, true)) {
                    throw new RuntimeException("Tabel {$t} dilindungi.");
                }

                if (Schema::hasTable($t)) {
                    $out[$t] = ['table' => $t, 'rows' => (int) DB::table($t)->count()];
                }
            }
        }

        return array_values($out);
    }

    /** Jumlah baris tiap kelompok, untuk ditampilkan di formulir. @return array<string, int> */
    public function counts(): array
    {
        $r = [];

        foreach (self::GROUPS as $k => $g) {
            $r[$k] = array_sum(array_map(fn (string $t): int => Schema::hasTable($t) ? (int) DB::table($t)->count() : 0, $g[1]));
        }

        return $r;
    }

    /** @param list<string> $keys @return list<array{table: string, rows: int}> */
    public function run(array $keys): array
    {
        $plan = $this->plan($keys);

        DB::transaction(function () use ($plan): void {
            foreach ($plan as $p) {
                DB::table($p['table'])->delete(); // FK cascade/set null mengikuti aturan tiap tabel
            }
        });

        foreach ($plan as $p) {
            try {
                if (DB::table($p['table'])->count() === 0 && ($seq = DB::selectOne("select pg_get_serial_sequence(?, 'id') as s", [$p['table']])?->s)) {
                    DB::statement('select setval(?, 1, false)', [$seq]);
                }
            } catch (\Throwable) {
                // tabel tanpa kolom id / tanpa sequence
            }
        }

        foreach ($keys as $k) {
            foreach (self::GROUPS[$k][2] as $dir) {
                Storage::disk('local')->deleteDirectory($dir);
            }
        }

        return $plan;
    }
}
