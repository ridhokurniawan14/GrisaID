<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'allow_parallel' => 'boolean'];

    public function label(): string
    {
        return $this->short_name ?: $this->name;
    }
}
