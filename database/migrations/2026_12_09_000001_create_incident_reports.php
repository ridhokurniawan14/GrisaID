<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Laporan siswa/guru (perundungan dll.) yang ditindaklanjuti BK. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_categories', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 80);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('incident_reports', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('ticket', 20)->nullable()->unique();
            $t->foreignId('category_id')->constrained('report_categories')->restrictOnDelete();
            $t->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete(); // null = anonim
            $t->boolean('is_anonymous')->default(false);
            $t->date('incident_date');
            $t->string('place', 120)->nullable();
            $t->text('description');
            $t->string('status', 12)->default('baru');          // baru | diterima | diproses | selesai | ditolak
            $t->string('severity', 10)->nullable();             // ringan | sedang | berat
            $t->foreignId('handler_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('reply_to_reporter')->nullable();
            $t->text('homeroom_note')->nullable();
            $t->boolean('notify_homeroom')->default(false);
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('incident_report_students', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('report_id')->constrained('incident_reports')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('role', 10)->default('terlapor');        // terlapor | korban
            $t->unique(['report_id', 'student_id']);
        });

        Schema::create('incident_report_files', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('report_id')->constrained('incident_reports')->cascadeOnDelete();
            $t->string('path');
            $t->string('name', 150);
            $t->unsignedInteger('size')->default(0);
            $t->timestamps();
        });

        Schema::create('incident_report_notes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('report_id')->constrained('incident_reports')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 10)->default('catatan');         // catatan | status
            $t->text('body');
            $t->timestamps();
        });

        $now = now();
        foreach (['Perundungan (bullying)', 'Kekerasan fisik', 'Kekerasan verbal / ancaman', 'Pelecehan', 'Narkoba / rokok / miras', 'Tawuran', 'Pencurian / perusakan', 'Pelanggaran tata tertib', 'Butuh konseling', 'Lainnya'] as $i => $n) {
            DB::table('report_categories')->insert(['name' => $n, 'sort' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_report_notes');
        Schema::dropIfExists('incident_report_files');
        Schema::dropIfExists('incident_report_students');
        Schema::dropIfExists('incident_reports');
        Schema::dropIfExists('report_categories');
    }
};
