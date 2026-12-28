<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tutor_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestamps();
            $table->unique(['tutor_id', 'name']);
        });
        Schema::create('tutor_group_members', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained('tutor_groups')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['group_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutor_group_members');
        Schema::dropIfExists('tutor_groups');
    }
};
