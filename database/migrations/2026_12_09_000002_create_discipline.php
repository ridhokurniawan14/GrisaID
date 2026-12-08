<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Poin pelanggaran/prestasi siswa (kumulatif sampai lulus) + tingkat SP/DO + surat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discipline_types', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 120);
            $t->string('kind', 12)->default('pelanggaran');      // pelanggaran | prestasi
            $t->unsignedSmallInteger('points')->default(0);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('discipline_levels', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 40);                               // SP 1, SP 2, SP 3, DO
            $t->string('letter_title', 120);                      // judul surat
            $t->unsignedSmallInteger('min_points');
            $t->timestamps();
        });

        Schema::create('discipline_records', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('type_id')->nullable()->constrained('discipline_types')->nullOnDelete();
            $t->string('kind', 12);
            $t->string('type_name', 120);                         // salinan agar riwayat tidak berubah
            $t->unsignedSmallInteger('points');
            $t->date('occurred_on');
            $t->string('note', 500)->nullable();
            $t->foreignId('report_id')->nullable()->constrained('incident_reports')->nullOnDelete();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('voided_at')->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('void_reason', 300)->nullable();
            $t->timestamps();
            $t->index(['student_id', 'voided_at']);
        });

        Schema::create('discipline_letters', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('level_id')->nullable()->constrained('discipline_levels')->nullOnDelete();
            $t->string('level_name', 40);
            $t->string('title', 120);
            $t->unsignedSmallInteger('level_min')->default(0);
            $t->unsignedSmallInteger('points_at_issue')->default(0);
            $t->string('number', 60);
            $t->date('issued_on');
            $t->string('note', 500)->nullable();
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('student_id');
        });

        // Contoh awal — sesuaikan dengan tata tertib sekolah di menu Jenis Poin & Tingkat SP.
        $now = now();
        $types = [
            ['Terlambat masuk sekolah', 'pelanggaran', 2],
            ['Atribut seragam tidak lengkap', 'pelanggaran', 5],
            ['Tidak masuk tanpa keterangan (alpa)', 'pelanggaran', 10],
            ['Membolos / keluar tanpa izin', 'pelanggaran', 20],
            ['Merokok / membawa rokok', 'pelanggaran', 30],
            ['Perundungan (bullying)', 'pelanggaran', 50],
            ['Berkelahi', 'pelanggaran', 50],
            ['Juara lomba tingkat sekolah', 'prestasi', 5],
            ['Juara lomba tingkat kabupaten', 'prestasi', 15],
        ];
        foreach ($types as $i => [$n, $k, $p]) {
            DB::table('discipline_types')->insert(['name' => $n, 'kind' => $k, 'points' => $p, 'sort' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([['SP 1', 'Surat Peringatan I', 25], ['SP 2', 'Surat Peringatan II', 50], ['SP 3', 'Surat Peringatan III', 75], ['DO', 'Surat Keputusan Pengeluaran Siswa', 100]] as [$n, $title, $min]) {
            DB::table('discipline_levels')->insert(['name' => $n, 'letter_title' => $title, 'min_points' => $min, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('discipline_letters');
        Schema::dropIfExists('discipline_records');
        Schema::dropIfExists('discipline_levels');
        Schema::dropIfExists('discipline_types');
    }
};
