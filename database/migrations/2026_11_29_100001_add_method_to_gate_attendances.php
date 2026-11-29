<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gate_attendances', function (Blueprint $t) {
            $t->string('method', 10)->default('qr')->after('status'); // qr | manual
        });
    }

    public function down(): void
    {
        Schema::table('gate_attendances', function (Blueprint $t) {
            $t->dropColumn('method');
        });
    }
};
