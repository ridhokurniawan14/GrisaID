<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisciplineLevel extends Model
{
    protected $guarded = [];

    protected $casts = ['min_points' => 'integer'];
}
