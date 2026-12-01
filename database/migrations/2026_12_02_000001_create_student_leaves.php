<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_leaves', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('type', 8); // sakit | izin
            $t->date('from_date');
            $t->date('to_date');
            $t->text('note')->nullable();
            $t->string('letter_path')->nullable(); // foto/PDF surat dari wali murid (disk privat)
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['student_id', 'from_date']);
        });

        Schema::table('gate_attendances', function (Blueprint $t): void {
            $t->unsignedBigInteger('leave_id')->nullable()->after('method')->index();
        });
    }

    public function down(): void
    {
        Schema::table('gate_attendances', function (Blueprint $t): void {
            $t->dropColumn('leave_id');
        });
        Schema::dropIfExists('student_leaves');
    }
};
