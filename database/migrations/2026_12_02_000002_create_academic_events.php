<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_events', function (Blueprint $t): void {
            $t->id();
            $t->string('title', 150);
            $t->string('type', 20);                       // lihat AcademicEvent::TYPES
            $t->date('start_date');
            $t->date('end_date');
            $t->boolean('is_holiday')->default(false);    // true = hari tidak efektif (absensi tidak dihitung)
            $t->text('description')->nullable();
            $t->timestamps();
            $t->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_events');
    }
};
