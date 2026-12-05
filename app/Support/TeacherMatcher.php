<?php

namespace App\Support;

use App\Models\Teacher;
use App\Models\TeacherScheduleRule;
use Illuminate\Support\Collection;

/** Mencocokkan teks dari Excel ke guru: kode guru dulu, lalu nama (abaikan gelar, tanda baca, huruf besar/kecil). */
final class TeacherMatcher
{
    /** @var Collection<int, array{id: string, name: string, full: string, label: string}> */
    private Collection $teachers;
    /** @var array<string, string> kode(huruf kecil) => id guru */
    private array $codes;

    public function __construct()
    {
        $this->teachers = Teacher::query()->where('status', 'aktif')->get()->map(fn (Teacher $t): array => [
            'id' => (string) $t->id, 'name' => self::norm((string) $t->name), 'full' => self::norm((string) $t->full_name), 'label' => (string) $t->full_name,
        ]);
        $this->codes = TeacherScheduleRule::query()->whereNotNull('code')->get()->mapWithKeys(fn ($r) => [mb_strtolower((string) $r->code) => (string) $r->teacher_id])->all();
    }

    public static function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s)) ?? '';
    }

    /** @return array{0: ?string, 1: ?string} [id guru, pesan galat] */
    public function find(string $input): array
    {
        $input = trim($input);

        if ($input === '') {
            return [null, 'guru kosong'];
        }

        if (isset($this->codes[mb_strtolower($input)])) {
            return [$this->codes[mb_strtolower($input)], null];
        }

        $n = self::norm($input);
        $hits = $this->teachers->filter(fn (array $t): bool => $t['full'] === $n || $t['name'] === $n)->values();

        if ($hits->isEmpty() && mb_strlen($n) >= 6) {
            // "RIDHO KURNIAWAN, M,Kom" → diawali nama guru; atau input lebih pendek dari nama
            $hits = $this->teachers->filter(fn (array $t): bool => $t['name'] !== '' && (str_starts_with($n, $t['name']) || str_starts_with($t['full'], $n)))->values();

            if ($hits->count() > 1) {
                $longest = $hits->max(fn (array $t): int => mb_strlen($t['name']));
                $hits = $hits->filter(fn (array $t): bool => mb_strlen($t['name']) === $longest)->values();
            }
        }

        return match (true) {
            $hits->count() === 1 => [$hits[0]['id'], null],
            $hits->isEmpty() => [null, "guru \"{$input}\" tidak ditemukan (isi kode guru di menu Kode & Ketersediaan Guru, atau samakan namanya)"],
            default => [null, "guru \"{$input}\" cocok dengan lebih dari satu orang: ".$hits->pluck('label')->implode('; ')],
        };
    }
}
