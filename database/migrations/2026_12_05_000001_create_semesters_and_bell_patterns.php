<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('semesters', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $t->string('name', 20);                // Ganjil / Genap
            $t->date('start_date');
            $t->date('end_date');
            $t->boolean('is_active')->default(false);
            $t->timestamps();
            $t->unique(['academic_year_id', 'name']);
        });

        // Pola jam pelajaran: satu pola berlaku untuk beberapa hari (mis. Senin–Kamis, Jumat).
        Schema::create('bell_patterns', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 60);
            $t->json('days');                      // ISO: 1=Senin … 7=Minggu
            $t->timestamps();
        });

        Schema::create('bell_periods', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('bell_pattern_id')->constrained('bell_patterns')->cascadeOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->string('label', 40);               // Jam ke-1, Istirahat, Ibadah …
            $t->time('start_time');
            $t->time('end_time');
            $t->boolean('is_break')->default(false); // true = bukan jam pelajaran
            $t->timestamps();
            $t->index(['bell_pattern_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bell_periods');
        Schema::dropIfExists('bell_patterns');
        Schema::dropIfExists('semesters');
    }
};
