<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('question_extraction_resolutions', function (Blueprint $table) {
            $table->id();
            $table->string('issue_id', 64);
            $table->string('issue_hash', 64);
            $table->foreignId('source_id')->constrained('lesson_question_sources')->restrictOnDelete();
            $table->unsignedInteger('source_revision');
            $table->string('source_sha256', 64);
            $table->string('kind', 16);
            $table->string('disposition', 24);
            $table->string('question_id', 64)->nullable();
            $table->foreign('question_id')->references('id')->on('question_reviews')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestamps();
            $table->index(['issue_id', 'source_revision']);
            $table->index(['source_id', 'source_revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_extraction_resolutions');
    }
};
