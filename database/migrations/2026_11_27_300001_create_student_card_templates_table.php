<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_card_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('entry_year')->nullable()->unique(); // null = template umum (cadangan)
            $t->string('front_path')->nullable();
            $t->string('back_path')->nullable();
            $t->string('text_color', 9)->default('#111827');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_card_templates');
    }
};
