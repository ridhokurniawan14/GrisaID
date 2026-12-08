<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Penugasan piket gerbang: akun (siswa OSIS / guru piket / petugas) boleh memindai hanya pada rentang tanggal & hari tertentu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gate_duties', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->date('from_date');
            $t->date('to_date');
            $t->json('days')->nullable();   // ISO 1=Senin … 7=Minggu; kosong = setiap hari dalam rentang
            $t->string('note', 120)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'from_date', 'to_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_duties');
    }
};
