<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->boolean('group_in_my_courses')->default(true);
            $table->string('my_courses_group_name', 100)->nullable();
        });

        Schema::table('package_access_requests', function (Blueprint $table) {
            $table->boolean('group_in_my_courses')->default(true);
            $table->string('my_courses_group_name', 100)->nullable();
            $table->timestamp('expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('package_access_requests', function (Blueprint $table) {
            $table->dropColumn(['group_in_my_courses', 'my_courses_group_name', 'expires_at']);
        });

        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn(['group_in_my_courses', 'my_courses_group_name']);
        });
    }
};
