<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('weekly_whatsapp_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->date('week_ending');
            $table->unsignedInteger('part');
            $table->json('parameters');
            $table->string('status', 20);
            $table->string('meta_message_id')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'week_ending', 'part']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_whatsapp_reports');
    }
};
