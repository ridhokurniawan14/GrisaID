<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherScheduleRule extends Model
{
    protected $guarded = [];

    protected $casts = ['off_days' => 'array', 'max_per_day' => 'integer'];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
