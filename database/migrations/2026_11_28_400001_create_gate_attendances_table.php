<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('gate_attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->date('date');
            $t->timestamp('scanned_at');
            $t->string('status', 12); // hadir|terlambat
            $t->unsignedBigInteger('scanned_by')->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'date']); // satu catatan masuk per siswa per hari
            $t->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_attendances');
    }
};
