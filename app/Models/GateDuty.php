<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GateDuty extends Model
{
    protected $guarded = [];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'days' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 'soon' | 'active' | 'closed' | 'off' (dalam rentang, tetapi hari ini bukan hari piketnya). */
    public function status(): string
    {
        $today = now('Asia/Jakarta');
        $ds = $today->toDateString();

        if ($ds < $this->from_date->toDateString()) {
            return 'soon';
        }
        if ($ds > $this->to_date->toDateString()) {
            return 'closed';
        }

        $days = array_map('intval', $this->days ?? []);

        return $days === [] || in_array((int) $today->format('N'), $days, true) ? 'active' : 'off';
    }
}
