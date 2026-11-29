<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('data_correction_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('field', 40);
            $t->text('current_value')->nullable();
            $t->text('proposed_value');
            $t->text('note')->nullable();
            $t->string('kk_path')->nullable(); // dihapus setelah diproses
            $t->string('status', 16)->default('pending')->index(); // pending|approved|rejected
            $t->string('reject_reason')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_correction_requests');
    }
};
