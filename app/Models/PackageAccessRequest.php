<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackageAccessRequest extends Model
{
    protected $fillable = [
        'user_id', 'package_id', 'package_name', 'grade_name', 'subjects',
        'duration_months', 'requested_price', 'status', 'expires_at',
        'group_in_my_courses', 'my_courses_group_name',
    ];

    protected $casts = [
        'subjects' => 'array',
        'group_in_my_courses' => 'boolean',
        'expires_at' => 'datetime',
        'requested_price' => 'decimal:2',
    ];

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
