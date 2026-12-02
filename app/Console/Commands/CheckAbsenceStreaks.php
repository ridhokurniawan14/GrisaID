<?php

namespace App\Console\Commands;

use App\Support\AbsenceStreakService;
use Illuminate\Console\Command;

class CheckAbsenceStreaks extends Command
{
    protected $signature = 'grisa:absence-alerts';

    protected $description = 'Deteksi siswa alpa berturut-turut dan buat peringatan untuk wali kelas / BK';

    public function handle(): int
    {
        $n = AbsenceStreakService::run();
        $this->info("Peringatan baru: {$n} (batas ".AbsenceStreakService::threshold().' hari berturut-turut).');

        return self::SUCCESS;
    }
}
