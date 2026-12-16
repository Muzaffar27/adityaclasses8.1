<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('practice_variations', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->char('pool', 64)->index();
            $table->char('parent', 64)->index();
            $table->string('key_version', 64);
            $table->json('snapshot');
            $table->string('status', 16)->index();
            $table->unsignedBigInteger('reviewer');
            $table->timestamps();
        });
        Schema::create('topic_practice_tests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('student_id');
            $table->char('pool', 64);
            $table->json('questions');
            $table->json('answers')->nullable();
            $table->json('results')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
            $table->index(['student_id','pool','created_at'], 'practice_history');
        });
    }
};
