<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ulasan guru oleh siswa (anonim).
 * Anonimitas: tabel jawaban (teacher_reviews, teacher_review_answers) TIDAK menyimpan siswa maupun waktu;
 * "siapa sudah mengisi" hanya ada di teacher_review_submissions dan tidak tertaut ke jawaban.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_review_questions', function (Blueprint $t): void {
            $t->id();
            $t->string('text', 255);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('teacher_review_periods', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $t->string('title', 120);
            $t->date('opens_on');
            $t->date('closes_on');
            $t->timestamps();
        });

        Schema::create('teacher_review_submissions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('period_id')->constrained('teacher_review_periods')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->unsignedBigInteger('classroom_id');
            $t->unsignedBigInteger('subject_id');
            $t->uuid('teacher_id');
            $t->unique(['period_id', 'student_id', 'classroom_id', 'subject_id', 'teacher_id'], 'trs_unique');
        });

        Schema::create('teacher_reviews', function (Blueprint $t): void {
            $t->uuid('id')->primary();   // acak (uuid4), tanpa urutan
            $t->foreignId('period_id')->constrained('teacher_review_periods')->cascadeOnDelete();
            $t->unsignedBigInteger('classroom_id');
            $t->unsignedBigInteger('subject_id');
            $t->uuid('teacher_id')->index();
            $t->text('comment')->nullable();
            $t->index(['period_id', 'teacher_id']);
        });

        Schema::create('teacher_review_answers', function (Blueprint $t): void {
            $t->foreignUuid('review_id')->constrained('teacher_reviews')->cascadeOnDelete();
            $t->foreignId('question_id')->constrained('teacher_review_questions')->restrictOnDelete();
            $t->unsignedTinyInteger('stars');
            $t->primary(['review_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_review_answers');
        Schema::dropIfExists('teacher_reviews');
        Schema::dropIfExists('teacher_review_submissions');
        Schema::dropIfExists('teacher_review_periods');
        Schema::dropIfExists('teacher_review_questions');
    }
};
