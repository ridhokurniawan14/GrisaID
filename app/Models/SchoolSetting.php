<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Identitas sekolah: selalu satu baris. Pakai SchoolSetting::current(). */
class SchoolSetting extends Model
{
    protected $fillable = ['name', 'short_name', 'address', 'city', 'phone', 'logo_path'];

    protected $attributes = ['name' => 'SMK PGRI 1 Giri Banyuwangi'];

    private static ?self $cached = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::$cached = null);
    }

    public static function current(): self
    {
        return self::$cached ??= static::query()->first() ?? new static;
    }
}
