<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('class_question_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 12);
            $table->uuid('attempt');
            $table->unsignedSmallInteger('number');
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->timestamp('requested_at')->nullable();
            $table->timestamps();
            $table->unique(['attempt', 'type', 'student_id', 'number'], 'class_question_scope');
        });
        Schema::create('class_explanations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('class_question_activity')->cascadeOnDelete();
            $table->foreignId('tutor_id')->constrained('users')->restrictOnDelete();
            $table->string('state', 12);
            $table->json('snapshot');
            $table->text('note')->nullable();
            foreach (['tutor', 'student'] as $side) {
                $table->json($side.'_ink')->nullable();
                $table->unsignedInteger($side.'_revision')->default(0);
            }
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_explanations');
        Schema::dropIfExists('class_question_activity');
    }
};
