<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalExemption extends Model
{
    protected $guarded = [];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date'];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}
