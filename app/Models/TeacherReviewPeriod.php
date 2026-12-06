<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherReviewPeriod extends Model
{
    protected $guarded = [];

    protected $casts = ['opens_on' => 'date', 'closes_on' => 'date'];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** 'soon' | 'open' | 'closed' menurut tanggal hari ini (WIB). */
    public function status(): string
    {
        $today = now('Asia/Jakarta')->toDateString();

        return match (true) {
            $today < $this->opens_on->toDateString() => 'soon',
            $today > $this->closes_on->toDateString() => 'closed',
            default => 'open',
        };
    }
}
