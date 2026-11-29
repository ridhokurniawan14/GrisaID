<?php

namespace App\Support;

use App\Models\DataCorrectionRequest;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan perbaikan data oleh siswa. Hanya kolom di daftar putih (TIDAK termasuk NISN/NIS/NIK).
 * Berkas KK disimpan privat dan DIHAPUS begitu pengajuan diputuskan.
 */
class DataCorrectionService
{
    /** field => [label, jenis, (relasi wali, kolom)] */
    public const FIELDS = [
        'full_name' => ['Nama lengkap', 'text'],
        'birth_place' => ['Tempat lahir', 'text'],
        'birth_date' => ['Tanggal lahir', 'date'],
        'gender' => ['Jenis kelamin', 'gender'],
        'address' => ['Alamat', 'text'],
        'phone' => ['No. HP', 'phone'],
        'ayah_name' => ['Nama ayah', 'text', 'ayah', 'name'],
        'ayah_occupation' => ['Pekerjaan ayah', 'text', 'ayah', 'occupation'],
        'ibu_name' => ['Nama ibu', 'text', 'ibu', 'name'],
        'ibu_occupation' => ['Pekerjaan ibu', 'text', 'ibu', 'occupation'],
        'wali_name' => ['Nama wali', 'text', 'wali', 'name'],
        'wali_occupation' => ['Pekerjaan wali', 'text', 'wali', 'occupation'],
    ];

    public static function disk()
    {
        return Storage::disk('local');
    }

    public static function label(string $field): string
    {
        return self::FIELDS[$field][0] ?? $field;
    }

    public static function currentValue(Student $s, string $field): ?string
    {
        $def = self::FIELDS[$field] ?? null;
        if (! $def) {
            return null;
        }
        if (isset($def[2])) {
            $g = StudentGuardian::query()->where('student_id', $s->id)->get()
                ->first(fn ($x) => ($x->relation instanceof \BackedEnum ? $x->relation->value : (string) $x->relation) === $def[2]);

            return $g?->{$def[3]};
        }
        $v = $s->{$field};
        if ($v instanceof \BackedEnum) {
            $v = $v->value;
        }

        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_scalar($v) ? (string) $v : null);
    }

    private function clean(string $field, string $value): string
    {
        $kind = self::FIELDS[$field][1];
        $value = trim(preg_replace('/\s+/u', ' ', $value));
        $err = fn (string $m) => throw ValidationException::withMessages(['proposed_value' => $m]);

        if ($value === '') {
            $err('Isian baru wajib diisi.');
        }
        if (mb_strlen($value) > 255) {
            $err('Isian terlalu panjang.');
        }
        if ($kind === 'date') {
            $d = \DateTime::createFromFormat('!Y-m-d', $value);
            if (! $d || $d->format('Y-m-d') !== $value || $d > new \DateTime('today')) {
                $err('Tanggal tidak valid.');
            }
        } elseif ($kind === 'gender') {
            $value = strtoupper($value);
            if (! in_array($value, ['L', 'P'], true)) {
                $err('Pilih Laki-laki atau Perempuan.');
            }
        } elseif ($kind === 'phone') {
            $value = preg_replace('/[\s\-]/', '', $value);
            if (! preg_match('/^\+?\d{8,15}$/', $value)) {
                $err('No. HP tidak valid.');
            }
        }

        return $value;
    }

    public function submit(Student $student, string $field, string $value, ?string $note, UploadedFile $kk): DataCorrectionRequest
    {
        if (! array_key_exists($field, self::FIELDS)) {
            throw ValidationException::withMessages(['field' => 'Data ini tidak bisa diajukan.']);
        }
        $value = $this->clean($field, $value);

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($kk->getRealPath());
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime] ?? null;
        if (! $ext) {
            throw ValidationException::withMessages(['kk' => 'Berkas KK harus berupa foto (JPG/PNG) atau PDF.']);
        }

        $current = self::currentValue($student, $field);
        if ((string) $current === $value) {
            throw ValidationException::withMessages(['proposed_value' => 'Isian baru sama dengan data saat ini.']);
        }
        if (DataCorrectionRequest::where('student_id', $student->id)->where('field', $field)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['field' => 'Pengajuan untuk data ini masih menunggu diperiksa.']);
        }

        $path = 'corrections/'.$student->uuid.'/'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4)).'.'.$ext;
        self::disk()->put($path, file_get_contents($kk->getRealPath()));

        return DataCorrectionRequest::create([
            'student_id' => $student->id, 'field' => $field, 'current_value' => $current, 'proposed_value' => $value,
            'note' => $note ? mb_substr(trim($note), 0, 300) : null, 'kk_path' => $path, 'status' => 'pending',
        ]);
    }

    public function approve(DataCorrectionRequest $req, ?User $by = null): void
    {
        DB::transaction(function () use ($req, $by) {
            $student = Student::findOrFail($req->student_id);
            $def = self::FIELDS[$req->field];

            if (isset($def[2])) {
                $guardian = StudentGuardian::query()->where('student_id', $student->id)->get()
                    ->first(fn ($x) => ($x->relation instanceof \BackedEnum ? $x->relation->value : (string) $x->relation) === $def[2]);
                if ($guardian) {
                    $guardian->forceFill([$def[3] => $req->proposed_value])->save();
                } else {
                    (new StudentGuardian)->forceFill(['student_id' => $student->id, 'relation' => $def[2], $def[3] => $req->proposed_value])->save();
                }
            } else {
                $student->forceFill([$req->field => $req->proposed_value])->save();
            }

            $this->finish($req, 'approved', null, $by);

            try {
                activity()->performedOn($student)->causedBy($by)
                    ->withProperties(['field' => $req->field, 'dari' => $req->current_value, 'menjadi' => $req->proposed_value])
                    ->log('Perbaikan data disetujui: '.self::label($req->field));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function reject(DataCorrectionRequest $req, string $reason, ?User $by = null): void
    {
        $this->finish($req, 'rejected', $reason, $by); // KK disimpan 7 hari agar bisa dibuka kembali
    }

    /** Buka kembali pengajuan yang ditolak (selama KK belum dihapus). */
    public function reopen(DataCorrectionRequest $req): bool
    {
        if ($req->status !== 'rejected' || ! $req->kk_path || ! self::disk()->exists($req->kk_path)) {
            return false;
        }
        if (DataCorrectionRequest::where('student_id', $req->student_id)->where('field', $req->field)->where('status', 'pending')->exists()) {
            return false;
        }
        $req->update(['status' => 'pending', 'reject_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null]);

        return true;
    }

    /** Batalkan pengajuan yang sudah disetujui: data dikembalikan ke nilai sebelumnya. */
    public function revert(DataCorrectionRequest $req, ?User $by = null): void
    {
        DB::transaction(function () use ($req, $by) {
            $student = Student::findOrFail($req->student_id);
            $def = self::FIELDS[$req->field];

            if (isset($def[2])) {
                $guardian = StudentGuardian::query()->where('student_id', $student->id)->get()
                    ->first(fn ($x) => ($x->relation instanceof \BackedEnum ? $x->relation->value : (string) $x->relation) === $def[2]);
                $guardian?->forceFill([$def[3] => $req->current_value])->save();
            } else {
                $student->forceFill([$req->field => $req->current_value])->save();
            }

            $req->update(['status' => 'rejected', 'reject_reason' => 'Dibatalkan oleh admin; data dikembalikan.', 'reviewed_by' => $by?->id, 'reviewed_at' => now()]);

            try {
                activity()->performedOn($student)->causedBy($by)
                    ->withProperties(['field' => $req->field, 'dari' => $req->proposed_value, 'menjadi' => $req->current_value])
                    ->log('Perbaikan data dibatalkan: '.self::label($req->field));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    private function finish(DataCorrectionRequest $req, string $status, ?string $reason, ?User $by): void
    {
        if ($status === 'approved' && $req->kk_path) {
            self::disk()->delete($req->kk_path); // disetujui: KK tidak perlu disimpan lagi
            $req->kk_path = null;
        }
        $req->update(['status' => $status, 'reject_reason' => $reason, 'kk_path' => $req->kk_path, 'reviewed_by' => $by?->id, 'reviewed_at' => now()]);
    }
}
