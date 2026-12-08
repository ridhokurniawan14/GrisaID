<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisciplineType extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'points' => 'integer', 'sort' => 'integer'];
}
