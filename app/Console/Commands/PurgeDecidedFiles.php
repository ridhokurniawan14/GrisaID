<?php

namespace App\Console\Commands;

use App\Models\DataCorrectionRequest;
use App\Models\StudentPhoto;
use App\Support\DataCorrectionService;
use App\Support\StudentPhotoService;
use Illuminate\Console\Command;

/** Hapus berkas foto ditolak dan KK ditolak yang sudah lewat 7 hari (hemat disk, kurangi dokumen sensitif). */
class PurgeDecidedFiles extends Command
{
    protected $signature = 'grisa:purge-files {--days=7}';
    protected $description = 'Hapus berkas foto/KK yang ditolak lebih dari N hari lalu';

    public function handle(): int
    {
        $cut = now()->subDays((int) $this->option('days'));
        $n = 0;

        StudentPhoto::where('status', 'rejected')->where('path', '!=', '')->where('reviewed_at', '<', $cut)->each(function ($p) use (&$n) {
            StudentPhotoService::disk()->delete($p->path);
            $p->update(['path' => '']);
            $n++;
        });

        DataCorrectionRequest::where('status', 'rejected')->whereNotNull('kk_path')->where('reviewed_at', '<', $cut)->each(function ($r) use (&$n) {
            DataCorrectionService::disk()->delete($r->kk_path);
            $r->update(['kk_path' => null]);
            $n++;
        });

        $this->info("Berkas dihapus: {$n}");

        return self::SUCCESS;
    }
}
