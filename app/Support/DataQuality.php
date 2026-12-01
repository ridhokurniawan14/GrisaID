<?php

namespace App\Support;

use App\Enums\StudentStatus;
use App\Models\Student;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pemeriksaan kelengkapan/kewajaran data siswa AKTIF. Tiap pemeriksaan = satu closure yang membatasi query ke siswa
 * yang BERMASALAH. "penting" = perlu beres sebelum data disetor ke operator Dapodik; "disarankan" = membantu fitur Grisa.
 */
final class DataQuality
{
    /** @return array<string, array{label: string, hint: string, level: string, apply: Closure}> */
    public static function checks(): array
    {
        $blank = fn(Builder $q, string $col): Builder => $q->where(fn($w) => $w->whereNull($col)->orWhereRaw("trim({$col}) = ''"));

        return [
            'nisn_kosong' => [
                'label' => 'NISN kosong',
                'hint' => 'Tanpa NISN siswa tidak bisa login dan tidak bisa dicek tagihannya.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $blank($q, 'nisn')
            ],
            'nisn_format' => [
                'label' => 'NISN bukan 10 angka',
                'hint' => 'NISN harus tepat 10 digit angka.',
                'level' => 'penting',
                'apply' => function (Builder $q) {
                    $q->whereNotNull('nisn');

                    return $q->getConnection()->getDriverName() === 'pgsql'
                        ? $q->whereRaw("nisn !~ '^[0-9]{10}$'")
                        : $q->whereRaw('length(nisn) <> 10');
                }
            ],
            'tgl_lahir_kosong' => [
                'label' => 'Tanggal lahir kosong',
                'hint' => 'Dipakai sebagai password awal, cek tagihan, dan wajib di Dapodik.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $q->whereNull('birth_date')
            ],
            'tgl_lahir_janggal' => [
                'label' => 'Tanggal lahir janggal',
                'hint' => 'Usia di luar 11–25 tahun: kemungkinan salah ketik tahun.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $q->whereNotNull('birth_date')->where(fn($w) => $w->whereDate('birth_date', '>', now()->subYears(11))->orWhereDate('birth_date', '<', now()->subYears(25)))
            ],
            'tempat_lahir_kosong' => [
                'label' => 'Tempat lahir kosong',
                'hint' => 'Wajib di Dapodik.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $blank($q, 'birth_place')
            ],
            'alamat_kosong' => [
                'label' => 'Alamat kosong',
                'hint' => 'Wajib di Dapodik.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $blank($q, 'address')
            ],
            'ortu_kosong' => [
                'label' => 'Nama ayah/ibu belum ada',
                'hint' => 'Minimal salah satu nama ayah atau ibu harus terisi.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $q->whereDoesntHave('guardians', fn($g) => $g->whereIn('relation', ['ayah', 'ibu'])->whereNotNull('name')->whereRaw("trim(name) <> ''"))
            ],
            'tanpa_kelas' => [
                'label' => 'Belum punya kelas (tahun ajaran aktif)',
                'hint' => 'Siswa aktif tetapi tidak ada penempatan kelas.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $q->whereDoesntHave('currentEnrollment')
            ],
            'ganda' => [
                'label' => 'Kemungkinan data ganda',
                'hint' => 'Ada siswa lain dengan nama dan tanggal lahir yang sama.',
                'level' => 'penting',
                'apply' => fn(Builder $q) => $q->whereNotNull('birth_date')->whereRaw('exists (select 1 from students s2 where s2.id <> students.id and s2.deleted_at is null and s2.birth_date = students.birth_date and lower(trim(s2.full_name)) = lower(trim(students.full_name)))')
            ],
            'nis_kosong' => [
                'label' => 'NIPD (NIS) kosong',
                'hint' => 'Nomor induk sekolah; biasanya terisi dari Dapodik.',
                'level' => 'disarankan',
                'apply' => fn(Builder $q) => $blank($q, 'nis')
            ],
            'wa_ortu_kosong' => [
                'label' => 'Nomor WA orang tua kosong',
                'hint' => 'Dibutuhkan wali kelas untuk menagih lewat WA (Dapodik tidak punya data ini).',
                'level' => 'disarankan',
                'apply' => fn(Builder $q) => $q->whereDoesntHave('guardians', fn($g) => $g->whereNotNull('whatsapp')->whereRaw("trim(whatsapp) <> ''"))
            ],
            'hp_siswa_kosong' => [
                'label' => 'Nomor HP siswa kosong',
                'hint' => 'Cadangan bila nomor orang tua tidak ada.',
                'level' => 'disarankan',
                'apply' => fn(Builder $q) => $blank($q, 'phone')
            ],
        ];
    }

    public static function base(): Builder
    {
        return Student::query()->where('status', StudentStatus::Active->value);
    }

    public static function query(string $key): Builder
    {
        $check = self::checks()[$key] ?? self::checks()['nisn_kosong'];

        return $check['apply'](self::base());
    }

    /** Siswa aktif dengan minimal satu masalah "penting". */
    public static function issuesQuery(): Builder
    {
        $checks = self::checks();

        return self::base()->where(function (Builder $w) use ($checks): void {
            foreach ($checks as $c) {
                if ($c['level'] === 'penting') {
                    $w->orWhere(fn(Builder $x) => $c['apply']($x));
                }
            }
        });
    }

    /** Siswa aktif tanpa masalah "penting" = siap disetor ke operator Dapodik. */
    public static function readyQuery(): Builder
    {
        return self::base()->whereNotIn('students.id', self::issuesQuery()->select('students.id'));
    }

    /** @return array{total: int, ready: int, issues: int, percent: int, counts: array<string, int>} */
    public static function summary(): array
    {
        $checks = self::checks();
        $total = self::base()->count();

        $counts = [];
        foreach ($checks as $key => $c) {
            $counts[$key] = self::query($key)->count();
        }

        $issues = self::issuesQuery()->count();

        return [
            'total' => $total,
            'issues' => $issues,
            'ready' => $total - $issues,
            'percent' => $total > 0 ? (int) floor(($total - $issues) / $total * 100) : 100,
            'counts' => $counts,
        ];
    }

    /** Daftar kekurangan satu siswa (hubungan guardians & kolom harus sudah dimuat). @return list<string> */
    public static function missing(Student $s): array
    {
        $m = [];
        $blank = fn($v) => $v === null || trim((string) $v) === '';

        if ($blank($s->nisn)) {
            $m[] = 'NISN';
        } elseif (! preg_match('/^\d{10}$/', (string) $s->nisn)) {
            $m[] = 'NISN tidak 10 angka';
        }
        if ($blank($s->nis)) {
            $m[] = 'NIPD';
        }
        if ($s->birth_date === null) {
            $m[] = 'Tgl lahir';
        } elseif ($s->birth_date->gt(now()->subYears(11)) || $s->birth_date->lt(now()->subYears(25))) {
            $m[] = 'Tgl lahir janggal';
        }
        if ($blank($s->birth_place)) {
            $m[] = 'Tempat lahir';
        }
        if ($blank($s->address)) {
            $m[] = 'Alamat';
        }
        $rel = fn($g): string => $g->relation instanceof \BackedEnum ? (string) $g->relation->value : (string) $g->relation; // kolom bisa di-cast enum
        if (! $s->guardians->contains(fn($g) => in_array($rel($g), ['ayah', 'ibu'], true) && ! $blank($g->name))) {
            $m[] = 'Nama ortu';
        }
        if (! $s->guardians->contains(fn($g) => ! $blank($g->whatsapp))) {
            $m[] = 'WA ortu';
        }
        if ($blank($s->phone)) {
            $m[] = 'HP siswa';
        }

        return $m;
    }
}
