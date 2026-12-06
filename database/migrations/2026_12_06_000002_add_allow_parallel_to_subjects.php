<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $t): void {
            // true = satu guru boleh mengajar mapel ini di 2 kelas pada jam yang sama (mis. PJOK digabung)
            $t->boolean('allow_parallel')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', fn (Blueprint $t) => $t->dropColumn('allow_parallel'));
    }
};
