<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absence_alerts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $t->date('from_date');                 // hari alpa pertama dalam rangkaian
            $t->date('to_date');                   // hari alpa terakhir (bertambah selama rangkaian berlanjut)
            $t->unsignedSmallInteger('streak_days');
            $t->boolean('ongoing')->default(true); // false bila rangkaian sudah terputus
            $t->timestamp('handled_at')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 500)->nullable();
            $t->timestamps();

            $t->unique(['student_id', 'from_date']); // satu peringatan per rangkaian
            $t->index(['handled_at', 'to_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absence_alerts');
    }
};
