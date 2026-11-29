<?php

namespace App\Support\Search;

use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Illuminate\Support\Facades\DB;

/**
 * Pencarian umum di header: siswa (nama, NISN, NIS, HP, alamat, nama/HP orang tua), guru, kelas.
 * Hasil membuka daftar resource yang bersangkutan dengan kata kunci sudah terisi (?tableSearch=).
 */
class SchoolSearchProvider implements GlobalSearchProvider
{
    /** URL halaman edit/detail data; bila resource tidak punya halaman itu, jatuh ke daftar tersaring. */
    private function target(string $resource, string $model, mixed $id, string $listPath, string $term): string
    {
        try {
            if (class_exists($resource) && class_exists($model) && ($record = $model::query()->find($id))) {
                foreach (['edit', 'view'] as $page) {
                    if (array_key_exists($page, $resource::getPages())) {
                        return $resource::getUrl($page, ['record' => $record]);
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return url('/admin/' . $listPath . '?tableSearch=' . rawurlencode($term));
    }

    public function getResults(string $query): ?GlobalSearchResults
    {
        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return null;
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
        $digits = preg_replace('/\D+/', '', $q);
        $results = GlobalSearchResults::make();

        try {
            $url = fn(string $path) => url('/admin/' . $path . '?tableSearch=' . rawurlencode($q));

            $students = DB::table('students as s')
                ->leftJoin('student_guardians as g', 'g.student_id', '=', 's.id')
                ->leftJoin('student_enrollments as e', function ($j) {
                    $j->on('e.student_id', '=', 's.id')->whereIn('e.academic_year_id', DB::table('academic_years')->where('is_active', true)->select('id'));
                })
                ->leftJoin('classrooms as c', 'c.id', '=', 'e.classroom_id')
                ->whereNull('s.deleted_at')
                ->where(function ($w) use ($like, $digits) {
                    $w->where('s.full_name', 'ilike', $like)->orWhere('s.nisn', 'like', $like)->orWhere('s.nis', 'ilike', $like)
                        ->orWhere('s.address', 'ilike', $like)->orWhere('g.name', 'ilike', $like);
                    if (strlen($digits) >= 4) {
                        $w->orWhere('s.phone', 'like', '%' . $digits . '%')->orWhere('g.whatsapp', 'like', '%' . $digits . '%');
                    }
                })
                ->groupBy('s.id', 's.full_name', 's.nisn', 'c.name')
                ->selectRaw("s.id, s.full_name, s.nisn, c.name as class, max(case when g.name ilike ? then g.name end) as guardian", [$like])
                ->orderBy('s.full_name')->limit(8)->get();

            if ($students->isNotEmpty()) $results->category('Siswa', $students->map(fn($s) => new GlobalSearchResult(
                title: $s->full_name,
                url: $this->target(\App\Filament\Resources\Students\StudentResource::class, \App\Models\Student::class, $s->id, 'students', $s->nisn ?: $q),
                details: array_filter(['NISN' => $s->nisn, 'Kelas' => $s->class, 'Orang tua' => $s->guardian && mb_stripos($s->guardian, $q) !== false ? $s->guardian : null]),
            ))->all());

            $teachers = DB::table('teachers')->where('name', 'ilike', $like)->orderBy('name')->limit(6)->get(['id', 'name']);
            if ($teachers->isNotEmpty()) $results->category('Guru', $teachers->map(fn($t) => new GlobalSearchResult(title: $t->name, url: $this->target(\App\Filament\Resources\Teachers\TeacherResource::class, \App\Models\Teacher::class, $t->id, 'teachers', $t->name)))->all());

            $classes = DB::table('classrooms as c')->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')
                ->where('c.name', 'ilike', $like)->orderBy('y.is_active', 'desc')->orderBy('c.name')->limit(6)->get(['c.id', 'c.name', 'y.code as year']);
            if ($classes->isNotEmpty()) $results->category('Kelas', $classes->map(fn($c) => new GlobalSearchResult(title: $c->name, url: $this->target(\App\Filament\Resources\Classrooms\ClassroomResource::class, \App\Models\Classroom::class, $c->id, 'classrooms', $c->name), details: ['Tahun ajaran' => $c->year]))->all());
        } catch (\Throwable $e) {
            report($e);
        }

        return $results;
    }
}
