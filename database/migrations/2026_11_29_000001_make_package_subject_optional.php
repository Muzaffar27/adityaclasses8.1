<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->foreignId('subject_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('packages')->whereNull('subject_id')->exists()) {
            throw new RuntimeException('Assign a subject to every package before making package subjects required again.');
        }

        Schema::table('packages', function (Blueprint $table) {
            $table->foreignId('subject_id')->nullable(false)->change();
        });
    }
};
