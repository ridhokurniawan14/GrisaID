<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BellPeriod extends Model
{
    protected $guarded = [];

    protected $casts = ['is_break' => 'boolean'];

    public function pattern(): BelongsTo
    {
        return $this->belongsTo(BellPattern::class, 'bell_pattern_id');
    }
}
