<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SchoolSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** GET /api/v1/branding (publik): nama, alamat, dan logo sekolah untuk tampilan aplikasi. Tidak memuat data pribadi. */
class BrandingController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            $s = SchoolSetting::current();
        } catch (Throwable) {
            $s = new SchoolSetting;
        }

        return response()
            ->json(['data' => [
                'name' => (string) $s->name,
                'short_name' => $s->short_name,
                'address' => trim(implode(', ', array_filter([(string) $s->address, (string) $s->city]))),
                'logo' => $this->logo($s->logo_path),
            ]])
            ->header('Cache-Control', 'public, max-age=300');
    }

    private function logo(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        try {
            $disk = Storage::disk('public');

            return $disk->exists($path) && $disk->size($path) <= 1_048_576
                ? 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path))
                : null;
        } catch (Throwable) {
            return null;
        }
    }
}
