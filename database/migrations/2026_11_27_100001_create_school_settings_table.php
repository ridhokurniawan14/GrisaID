<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Identitas sekolah (satu baris): sumber nama & logo untuk seluruh aplikasi Grisa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('singleton')->default(true)->unique(); // hanya boleh ada SATU baris
            $table->string('name')->default('SMK PGRI 1 Giri Banyuwangi');
            $table->string('short_name', 50)->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('logo_path')->nullable(); // disk public
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_settings');
    }
};
