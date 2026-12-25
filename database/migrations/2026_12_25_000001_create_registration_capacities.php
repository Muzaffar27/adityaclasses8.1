<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_capacities', function (Blueprint $table) {
            $table->string('grade', 30);
            $table->string('subject', 100);
            $table->unsignedInteger('capacity');
            $table->primary(['grade', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_capacities');
    }
};
