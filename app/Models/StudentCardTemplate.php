<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentCardTemplate extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    /** Template untuk angkatan tertentu; bila tidak ada, template umum (entry_year kosong). */
    public static function forEntryYear(?int $year): ?self
    {
        $q = static::query()->where('is_active', true);

        if ($year && ($t = (clone $q)->where('entry_year', $year)->first())) {
            return $t;
        }

        return $q->whereNull('entry_year')->first();
    }
}
