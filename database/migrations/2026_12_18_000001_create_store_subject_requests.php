<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_subject_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('lesson_access_id');
            $table->string('title');
            $table->string('grade_name');
            $table->unsignedSmallInteger('duration_months');
            $table->decimal('requested_price', 10, 2);
            $table->string('source', 16);
            $table->string('status', 12);
            $table->timestamps();
            $table->index(['lesson_access_id', 'status']);
            $table->index('created_at');
        });

        DB::table('lesson_access')
            ->join('grades', 'grades.id', '=', 'lesson_access.grade_id')
            ->join('subjects', 'subjects.id', '=', 'lesson_access.subject_id')
            ->whereRaw("COALESCE(lesson_access.submitted_source, lesson_access.source) = 'store'")
            ->whereNotNull('lesson_access.created_at')
            ->select('lesson_access.*', 'grades.name as grade_name', 'subjects.name as title')
            ->chunkById(250, function ($accesses) {
                $packages = Schema::hasTable('package_access_requests')
                    ? DB::table('package_access_requests')->whereIn('user_id', $accesses->pluck('user_id')->unique())
                        ->where('source', 'store')->where('status', 'accepted')->get()->groupBy('user_id')
                    : collect();

                $rows = [];
                foreach ($accesses as $access) {
                    // A package approval can create a zero-priced subject grant. The package itself is already in history.
                    if ($access->status === 'accepted' && (float) $access->requested_price === 0.0
                        && $this->isPackageGrant($access, $packages->get($access->user_id, collect()))) {
                        continue;
                    }
                    $rows[] = [
                        'user_id' => $access->user_id,
                        'lesson_access_id' => $access->id,
                        'title' => $access->title,
                        'grade_name' => $access->grade_name,
                        'duration_months' => $access->duration_months,
                        'requested_price' => $access->requested_price,
                        'source' => $access->source,
                        'status' => $access->status,
                        'created_at' => $access->created_at,
                        'updated_at' => $access->updated_at,
                    ];
                }
                if ($rows) {
                    DB::table('store_subject_requests')->insert($rows);
                }
            }, 'lesson_access.id', 'id');
    }

    private function isPackageGrant(object $access, $packages): bool
    {
        foreach ($packages as $package) {
            if ($access->created_at < $package->created_at || $access->expires_at !== $package->expires_at) {
                continue;
            }
            foreach (json_decode($package->subjects, true) ?? [] as $subject) {
                if ((int) $subject['grade_id'] === (int) $access->grade_id
                    && (int) $subject['subject_id'] === (int) $access->subject_id) {
                    return true;
                }
            }
        }
        return false;
    }

    public function down(): void
    {
        Schema::dropIfExists('store_subject_requests');
    }
};
