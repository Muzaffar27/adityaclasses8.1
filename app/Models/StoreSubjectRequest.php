<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StoreSubjectRequest extends Model
{
    protected $fillable = [
        'user_id', 'lesson_access_id', 'title', 'grade_name', 'duration_months',
        'requested_price', 'source', 'status',
    ];

    public static function record(LessonAccess $access): void
    {
        self::updateOrCreate(
            ['lesson_access_id' => $access->id, 'status' => 'pending'],
            [
                'user_id' => $access->user_id,
                'title' => $access->subject->name,
                'grade_name' => $access->grade?->name ?? 'Grade not assigned',
                'duration_months' => $access->duration_months,
                'requested_price' => $access->requested_price,
                'source' => $access->source,
            ]
        );
    }

    public function scopePendingForAccess(Builder $query, $ids): Builder
    {
        return $query->whereIn('lesson_access_id', $ids)->where('status', 'pending');
    }
}
