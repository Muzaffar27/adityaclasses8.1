<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        // An upgrade request must coexist with the current classroom grant until approval.
        // Approval expires the classroom grant atomically before activating store access.
        // Inspect the actual index even when Laravel is previewing the migration.
        $legacyIndex = $connection->getPdo()->query(
            "SHOW INDEX FROM lesson_access WHERE Key_name = 'unique_access'"
        )->fetchAll();

        if ($legacyIndex) {
            Schema::table('lesson_access', function (Blueprint $table) {
                $table->dropUnique('unique_access');
            });
        }
    }

    public function down(): void
    {
        // Restoring the old index would prevent pending upgrades and retained access history.
    }
};
