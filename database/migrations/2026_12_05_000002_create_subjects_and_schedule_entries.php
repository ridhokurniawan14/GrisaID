<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $t): void {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->string('name', 120)->unique();
            $t->string('short_name', 30)->nullable();   // tampil di kotak jadwal yang sempit
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Satu baris = satu kelas pada satu jam pelajaran di satu hari dalam satu semester.
        Schema::create('schedule_entries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $t->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $t->unsignedTinyInteger('day');             // ISO 1=Senin … 7=Minggu
            $t->foreignId('bell_period_id')->constrained('bell_periods')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $t->foreignUuid('teacher_id')->constrained('teachers')->restrictOnDelete();
            $t->timestamps();

            $t->unique(['semester_id', 'classroom_id', 'day', 'bell_period_id']);
            $t->index(['semester_id', 'teacher_id', 'day', 'bell_period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_entries');
        Schema::dropIfExists('subjects');
    }
};
