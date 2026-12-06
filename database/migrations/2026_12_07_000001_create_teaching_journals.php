<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris = satu pertemuan (blok jam berturut-turut) satu guru di satu kelas pada satu tanggal.
        Schema::create('teaching_journals', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $t->date('date');
            $t->foreignUuid('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $t->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->unsignedTinyInteger('jam_from');
            $t->unsignedTinyInteger('jam_to');
            $t->string('start_time', 5);
            $t->string('end_time', 5);
            $t->string('topic', 500);
            $t->text('notes')->nullable();
            $t->timestamps();

            $t->unique(['date', 'teacher_id', 'classroom_id', 'jam_from']);
            $t->index(['date', 'teacher_id']);
        });

        Schema::create('journal_absences', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('journal_id')->constrained('teaching_journals')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('status', 10);               // sakit | izin | alpa
            $t->string('note', 200)->nullable();
            $t->timestamps();

            $t->unique(['journal_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_absences');
        Schema::dropIfExists('teaching_journals');
    }
};
