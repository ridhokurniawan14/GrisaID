<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Announcement extends Model
{
    protected $guarded = [];

    protected $casts = [
        'classroom_ids' => 'array',
        'is_pinned' => 'boolean',
        'is_published' => 'boolean',
        'publish_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $a) {
            if ($a->attachment_path) {
                Storage::disk('local')->delete($a->attachment_path);
            }
        });
    }

    /** Sedang tayang: terbit, sudah waktunya, belum kedaluwarsa. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_published', true)
            ->where(fn($w) => $w->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->where(fn($w) => $w
                ->where('expires_at', '>', now())
                ->orWhere(fn($x) => $x->whereNull('expires_at')
                    ->whereRaw("coalesce(publish_at, created_at) >= ?", [now()->subDays(7)])));
    }

    /** Yang boleh dilihat akun ini (siswa: semua/siswa/kelasnya; guru: semua/guru). */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $type = $user->account_type;
        $classId = null;

        if ($type === 'student' && $user->student_id) {
            try {
                $classId = DB::table('student_enrollments as e')
                    ->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
                    ->where('e.student_id', $user->student_id)->where('y.is_active', true)
                    ->value('e.classroom_id');
            } catch (\Throwable) {
                $classId = null;
            }
        }

        return $q->where(function (Builder $w) use ($type, $classId) {
            $w->where('audience', 'all');
            if ($type === 'student') {
                $w->orWhere('audience', 'students');
                if ($classId) {
                    $w->orWhere(fn($c) => $c->where('audience', 'class')->whereJsonContains('classroom_ids', (int) $classId));
                }
            } elseif ($type === 'teacher') {
                $w->orWhere('audience', 'teachers');
            }
        });
    }
}
