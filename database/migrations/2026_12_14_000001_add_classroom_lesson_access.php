<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_access', function (Blueprint $table) {
            $table->string('source', 16)->default('store');
            $table->index(['user_id', 'grade_id', 'subject_id', 'source'], 'lesson_access_user_course_source');
            $table->index(['source', 'status', 'grade_id', 'subject_id'], 'lesson_access_source_status_course');
        });

        Schema::create('classroom_topic_releases', function (Blueprint $table) {
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 255);
            $table->primary(['grade_id', 'subject_id', 'topic'], 'classroom_topic_releases_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_topic_releases');

        Schema::table('lesson_access', function (Blueprint $table) {
            $table->dropIndex('lesson_access_user_course_source');
            $table->dropIndex('lesson_access_source_status_course');
            $table->dropColumn('source');
        });
    }
};
