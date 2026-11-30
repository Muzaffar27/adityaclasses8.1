<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->boolean('whole_package')->default(false);
        });

        Schema::create('package_access_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('package_name');
            $table->string('grade_name');
            $table->json('subjects');
            $table->unsignedTinyInteger('duration_months');
            $table->decimal('requested_price', 10, 2);
            $table->string('status', 12)->default('pending');
            $table->timestamps();
            $table->index(['user_id', 'package_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_access_requests');
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('whole_package');
        });
    }
};
