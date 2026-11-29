<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentPhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Unggah → (pending) → disetujui operator → tampil. Berkas disimpan di disk privat, tidak pernah publik. */
class StudentPhotoService
{
    public const W = 600;
    public const H = 800;

    public static function disk()
    {
        return Storage::disk('local');
    }

    public function submit(Student $student, UploadedFile $file): StudentPhoto
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['photo' => 'Berkas harus berupa foto JPG, PNG, atau WebP.']);
        }
        [$w, $h] = $info;
        if ($w < 300 || $h < 400 || $w * $h > 40_000_000) {
            throw ValidationException::withMessages(['photo' => 'Ukuran foto terlalu kecil (minimal 300×400 piksel).']);
        }

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
            IMAGETYPE_PNG => @imagecreatefrompng($file->getRealPath()),
            default => @imagecreatefromwebp($file->getRealPath()),
        };
        if (! $src) {
            throw ValidationException::withMessages(['photo' => 'Foto tidak dapat dibaca.']);
        }

        // Potong tengah rasio 3:4 lalu perkecil ke 600x800.
        $ratio = self::W / self::H;
        $cw = $w; $ch = (int) round($w / $ratio);
        if ($ch > $h) { $ch = $h; $cw = (int) round($h * $ratio); }
        $x = (int) (($w - $cw) / 2);
        $y = (int) max(0, ($h - $ch) * 0.25); // sedikit condong ke atas supaya wajah tidak terpotong
        $dst = imagecreatetruecolor(self::W, self::H);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $x, $y, self::W, self::H, $cw, $ch);

        ob_start();
        imagejpeg($dst, null, 88);
        $jpeg = ob_get_clean();

        $path = 'student-photos/'.$student->uuid.'/'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4)).'.jpg';

        return DB::transaction(function () use ($student, $path, $jpeg) {
            // Hanya satu pengajuan menunggu per siswa.
            StudentPhoto::where('student_id', $student->id)->where('status', 'pending')->get()->each(function ($p) {
                self::disk()->delete($p->path);
                $p->delete();
            });
            self::disk()->put($path, $jpeg);

            return StudentPhoto::create([
                'student_id' => $student->id, 'path' => $path, 'status' => 'pending', 'uploaded_at' => now(),
            ]);
        });
    }

    public function approve(StudentPhoto $photo, ?User $by = null): void
    {
        DB::transaction(function () use ($photo, $by) {
            StudentPhoto::where('student_id', $photo->student_id)->where('status', 'approved')->where('id', '!=', $photo->id)->get()
                ->each(function ($old) {
                    self::disk()->delete($old->path);
                    $old->delete();
                });
            $photo->update(['status' => 'approved', 'rejected_reason' => null, 'reviewed_by' => $by?->id, 'reviewed_at' => now()]);
        });
    }

    /** Batalkan persetujuan (salah klik): kembali ke 'menunggu' dengan berkas yang sama. */
    public function revoke(StudentPhoto $photo): bool
    {
        if (StudentPhoto::where('student_id', $photo->student_id)->where('status', 'pending')->exists()) {
            return false; // siswa sudah mengunggah foto baru; selesaikan yang itu dulu
        }
        $photo->update(['status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null]);

        return true;
    }

    public function reject(StudentPhoto $photo, ?string $reason, ?User $by = null): void
    {
        // Berkas ditolak disimpan sementara (7 hari) supaya keputusan bisa dibuka kembali; lalu dihapus oleh `grisa:purge-files`.
        $photo->update(['status' => 'rejected', 'rejected_reason' => $reason, 'reviewed_by' => $by?->id, 'reviewed_at' => now()]);
    }

    /** Buka kembali foto yang ditolak (selama berkasnya masih ada) -> kembali ke 'menunggu'. */
    public function reopen(StudentPhoto $photo): bool
    {
        if ($photo->status !== 'rejected' || $photo->path === '' || ! self::disk()->exists($photo->path)) {
            return false;
        }
        if (StudentPhoto::where('student_id', $photo->student_id)->where('status', 'pending')->exists()) {
            return false;
        }
        $photo->update(['status' => 'pending', 'rejected_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null]);

        return true;
    }
}
