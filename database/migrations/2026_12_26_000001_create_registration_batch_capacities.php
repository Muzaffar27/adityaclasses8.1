<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_batch_capacities', function (Blueprint $table) {
            $table->string('grade', 30);
            $table->string('subject', 100);
            $table->string('batch', 30);
            $table->unsignedInteger('capacity');
            $table->primary(['grade', 'subject', 'batch']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_batch_capacities');
    }
};
