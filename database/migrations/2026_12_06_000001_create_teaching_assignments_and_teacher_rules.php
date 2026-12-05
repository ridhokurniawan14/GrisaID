<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Beban mengajar: guru X mengajar mapel Y di kelas Z sebanyak N jam per minggu (masukan untuk pembuat jadwal otomatis).
        Schema::create('teaching_assignments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $t->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $t->foreignUuid('teacher_id')->constrained('teachers')->restrictOnDelete();
            $t->unsignedTinyInteger('hours');           // jam per minggu
            $t->string('blocks', 20)->nullable();        // pola blok, mis. "2+2"; kosong = otomatis
            $t->timestamps();
            $t->unique(['semester_id', 'classroom_id', 'subject_id']);
            $t->index(['semester_id', 'teacher_id']);
        });

        // Kode guru (seperti di aSc) dan batasan: hari libur mengajar, maksimal jam per hari.
        Schema::create('teacher_schedule_rules', function (Blueprint $t): void {
            $t->id();
            $t->foreignUuid('teacher_id')->unique()->constrained('teachers')->cascadeOnDelete();
            $t->string('code', 12)->nullable()->unique();
            $t->json('off_days')->nullable();            // ISO hari yang tidak bisa mengajar
            $t->unsignedTinyInteger('max_per_day')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_schedule_rules');
        Schema::dropIfExists('teaching_assignments');
    }
};
