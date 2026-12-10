<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'grisaid:backup {--label=auto : label berkas} {--keep=14 : jumlah cadangan "auto" yang disimpan} {--files : sertakan foto & lampiran}';

    protected $description = 'Buat cadangan GrisaID (pg_dump, opsional + berkas) dan hapus cadangan otomatis yang lama';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $r = $backup->create((string) $this->option('label'), (bool) $this->option('files'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Cadangan dibuat: '.$r['name'].' ('.number_format($r['size'] / 1048576, 2).' MB)'.($r['files'] !== null ? ' + '.$r['files'].' berkas' : ''));

        if ($this->option('label') === 'auto' && ($n = $backup->prune((int) $this->option('keep'))) > 0) {
            $this->line("Cadangan lama dihapus: {$n}");
        }

        return self::SUCCESS;
    }
}
