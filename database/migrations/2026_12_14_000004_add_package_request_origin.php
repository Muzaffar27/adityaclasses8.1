<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('package_access_requests', function (Blueprint $table) {
            $table->string('submitted_source', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('package_access_requests', function (Blueprint $table) {
            $table->dropColumn('submitted_source');
        });
    }
};
