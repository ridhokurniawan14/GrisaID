<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kelas yang tidak perlu diisi jurnalnya pada rentang tanggal tertentu (mis. PKL). Tanggal kosong = seluruh semester. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_exemptions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $t->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $t->date('from_date')->nullable();
            $t->date('to_date')->nullable();
            $t->string('reason', 80)->default('PKL');
            $t->timestamps();
            $t->index(['semester_id', 'classroom_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_exemptions');
    }
};
