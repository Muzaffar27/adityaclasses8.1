<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_paper_attempts', function (Blueprint $table) {
            $table->json('marking_results')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('test_paper_attempts', function (Blueprint $table) {
            $table->dropColumn('marking_results');
        });
    }
};
