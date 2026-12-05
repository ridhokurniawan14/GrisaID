<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BellPattern extends Model
{
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected $guarded = [];

    protected $casts = ['days' => 'array'];

    public function periods(): HasMany
    {
        return $this->hasMany(BellPeriod::class)->orderBy('sort');
    }

    public function daysLabel(): string
    {
        return collect($this->days ?? [])->map(fn ($d): string => self::DAYS[(int) $d] ?? '?')->implode(', ');
    }

    /** Pola yang berlaku untuk tanggal (Y-m-d) tertentu, atau null. */
    public static function forDate(string $date): ?self
    {
        $iso = (int) date('N', strtotime($date));

        return static::query()->with('periods')->get()->first(fn (self $p): bool => in_array($iso, array_map('intval', $p->days ?? []), true));
    }
}
