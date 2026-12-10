<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Cadangan & pemulihan GrisaID: database PostgreSQL (pg_dump / pg_restore, format custom) + berkas opsional
 * (foto siswa, lampiran laporan, logo) dalam satu zip pendamping bernama sama.
 */
class DatabaseBackup
{
    private const NAME = '/^grisaid_\d{8}_\d{6}_[a-z0-9-]+\.dump$/';

    public function dir(): string
    {
        $dir = storage_path('app/backups');

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    private function bin(string $tool): string
    {
        $folder = config('grisa.pg_bin');
        $exe = PHP_OS_FAMILY === 'Windows' ? $tool.'.exe' : $tool;

        return $folder ? rtrim((string) $folder, '\\/').DIRECTORY_SEPARATOR.$exe : $exe;
    }

    /** @return array<string, mixed> */
    private function conn(): array
    {
        return config('database.connections.'.config('database.default'));
    }

    /** @param list<string> $args */
    private function process(string $tool, array $args, int $timeout = 900): Process
    {
        $c = $this->conn();
        $p = new Process(array_merge([$this->bin($tool)], $args), null, ['PGPASSWORD' => (string) ($c['password'] ?? ''), 'PGCLIENTENCODING' => 'UTF8']);
        $p->setTimeout($timeout);

        return $p;
    }

    /** @return list<string> */
    private function connArgs(): array
    {
        $c = $this->conn();

        return ['-h', (string) ($c['host'] ?? '127.0.0.1'), '-p', (string) ($c['port'] ?? 5432), '-U', (string) ($c['username'] ?? 'postgres')];
    }

    /** @return array{ok: bool, version: ?string, error: ?string, zip: bool} */
    public function check(): array
    {
        $zip = class_exists(ZipArchive::class);

        try {
            $p = $this->process('pg_dump', ['--version'], 15);
            $p->run();

            if (! $p->isSuccessful()) {
                return ['ok' => false, 'version' => null, 'error' => trim($p->getErrorOutput()) ?: 'pg_dump gagal dijalankan.', 'zip' => $zip];
            }

            return ['ok' => true, 'version' => trim($p->getOutput()), 'error' => null, 'zip' => $zip];
        } catch (\Throwable $e) {
            return ['ok' => false, 'version' => null, 'error' => 'pg_dump tidak ditemukan. Isi PG_BIN_PATH di .env dengan folder bin PostgreSQL.', 'zip' => $zip];
        }
    }

    public function zipName(string $dump): string
    {
        return Str::replaceLast('.dump', '.files.zip', $dump);
    }

    public function hasFiles(string $dump): bool
    {
        return is_file($this->dir().DIRECTORY_SEPARATOR.$this->zipName($dump));
    }

    /** @return array{name: string, size: int, files: int|null} */
    public function create(string $label = 'manual', bool $withFiles = false): array
    {
        set_time_limit(0);
        $label = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-') ?: 'manual';
        $name = 'grisaid_'.now()->format('Ymd_His').'_'.$label.'.dump';
        $path = $this->dir().DIRECTORY_SEPARATOR.$name;

        $p = $this->process('pg_dump', [...$this->connArgs(), '-Fc', '--no-owner', '--no-privileges', '-f', $path, (string) $this->conn()['database']]);
        $p->run();

        if (! $p->isSuccessful() || ! is_file($path) || filesize($path) === 0) {
            @unlink($path);

            throw new RuntimeException('Cadangan gagal dibuat: '.($this->clean($p->getErrorOutput()) ?: 'pg_dump tidak menghasilkan berkas.'));
        }

        $count = null;

        if ($withFiles) {
            try {
                $count = $this->zipFiles($this->dir().DIRECTORY_SEPARATOR.$this->zipName($name));
            } catch (\Throwable $e) {
                @unlink($path);

                throw $e;
            }
        }

        return ['name' => $name, 'size' => (int) filesize($path), 'files' => $count];
    }

    /** Zip seluruh storage/app (foto, lampiran, logo) kecuali folder cadangan & temporer. */
    private function zipFiles(string $zipPath): int
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip tidak aktif, berkas tidak dapat dicadangkan.');
        }

        $root = storage_path('app');
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat zip berkas.');
        }

        $n = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            fn (\SplFileInfo $f): bool => ! ($f->isDir() && in_array($f->getFilename(), ['backups', 'livewire-tmp'], true)) && $f->getFilename() !== '.gitignore',
        ));

        foreach ($it as $f) {
            if ($f->isFile()) {
                $zip->addFile($f->getPathname(), 'files/'.str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1)));
                $n++;
            }
        }

        if ($n === 0) {
            $zip->addFromString('files/.empty', '');
        }

        if (! $zip->close()) {
            @unlink($zipPath);

            throw new RuntimeException('Gagal menyimpan zip berkas.');
        }

        return $n;
    }

    /** @return list<array{name: string, size: int, at: Carbon, label: string, files: int}> */
    public function list(): array
    {
        $out = [];

        foreach (glob($this->dir().DIRECTORY_SEPARATOR.'grisaid_*.dump') ?: [] as $f) {
            $n = basename($f);

            if (! preg_match(self::NAME, $n)) {
                continue;
            }

            $z = $this->dir().DIRECTORY_SEPARATOR.$this->zipName($n);
            $out[] = [
                'name' => $n, 'size' => (int) filesize($f), 'at' => Carbon::createFromTimestamp(filemtime($f), config('app.timezone')),
                'label' => (string) preg_replace('/^grisaid_\d{8}_\d{6}_|\.dump$/', '', $n), 'files' => is_file($z) ? (int) filesize($z) : 0,
            ];
        }

        usort($out, fn ($a, $b) => $b['at']->timestamp <=> $a['at']->timestamp);

        return $out;
    }

    public function path(string $name): string
    {
        if (! preg_match(self::NAME, $name) || ! is_file($this->dir().DIRECTORY_SEPARATOR.$name)) {
            throw new RuntimeException('Berkas cadangan tidak ditemukan.');
        }

        return $this->dir().DIRECTORY_SEPARATOR.$name;
    }

    public function filesPath(string $name): string
    {
        $this->path($name);
        $z = $this->dir().DIRECTORY_SEPARATOR.$this->zipName($name);

        if (! is_file($z)) {
            throw new RuntimeException('Cadangan ini tidak menyertakan berkas.');
        }

        return $z;
    }

    public function delete(string $name): void
    {
        @unlink($this->path($name));
        @unlink($this->dir().DIRECTORY_SEPARATOR.$this->zipName($name));
    }

    /** Simpan hanya $keep cadangan terbaru (khusus yang berlabel "auto"). */
    public function prune(int $keep): int
    {
        $auto = array_values(array_filter($this->list(), fn ($b) => $b['label'] === 'auto'));
        $n = 0;

        foreach (array_slice($auto, max(1, $keep)) as $b) {
            $this->delete($b['name']);
            $n++;
        }

        return $n;
    }

    /** Masukkan berkas .dump hasil unggahan (mis. dari server lain) ke daftar cadangan. */
    public function import(string $tmpPath): string
    {
        $v = $this->process('pg_restore', ['-l', $tmpPath], 60);
        $v->run();

        if (! $v->isSuccessful()) {
            @unlink($tmpPath);

            throw new RuntimeException('Berkas bukan cadangan PostgreSQL yang valid.');
        }

        $name = 'grisaid_'.now()->format('Ymd_His').'_unggahan.dump';
        rename($tmpPath, $this->dir().DIRECTORY_SEPARATOR.$name);

        return $name;
    }

    /** Pulihkan database (satu transaksi; gagal = tidak berubah), lalu berkas bila diminta dan tersedia. */
    public function restore(string $name, bool $withFiles = false): void
    {
        set_time_limit(0);
        $path = $this->path($name);

        $v = $this->process('pg_restore', ['-l', $path], 60);
        $v->run();

        if (! $v->isSuccessful()) {
            throw new RuntimeException('Berkas cadangan tidak valid: '.($this->clean($v->getErrorOutput()) ?: 'tidak dapat dibaca.'));
        }

        $this->create('sebelum-restore');

        $p = $this->process('pg_restore', [...$this->connArgs(), '-d', (string) $this->conn()['database'], '--clean', '--if-exists', '--no-owner', '--no-privileges', '--single-transaction', '--exit-on-error', $path], 1800);
        $p->run();

        if (! $p->isSuccessful()) {
            throw new RuntimeException('Pemulihan gagal (database tidak diubah): '.($this->clean($p->getErrorOutput()) ?: 'pg_restore error.'));
        }

        if ($withFiles && $this->hasFiles($name)) {
            $this->unzipFiles($this->filesPath($name));
        }
    }

    private function unzipFiles(string $zipPath): void
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Database dipulihkan, tetapi zip berkas tidak dapat dibuka.');
        }

        $root = storage_path('app');

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            // tolak path berbahaya (zip-slip) dan hanya terima isi "files/"
            if (! str_starts_with($entry, 'files/') || str_contains($entry, '..') || str_ends_with($entry, '/') || str_ends_with($entry, '.empty')) {
                continue;
            }

            $dest = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, substr($entry, 6));

            if (! is_dir(dirname($dest))) {
                mkdir(dirname($dest), 0775, true);
            }

            $in = $zip->getStream($entry);

            if ($in) {
                file_put_contents($dest, $in);
                fclose($in);
            }
        }

        $zip->close();
    }

    private function clean(string $s): string
    {
        return Str::limit(trim(str_replace((string) ($this->conn()['password'] ?? "\0"), '***', $s)), 300);
    }
}
