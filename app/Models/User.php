<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const TUTOR_TOOLS = [
        'registrations', 'students', 'testPapers', 'liveClass', 'access',
        'lessons', 'packageList', 'questionReview', 'answerReview', 'generation',
        'announcement', 'whatsapp', 'homeImages', 'demoVideos', 'footerContent',
    ];

    public function canUseTutorTool(string ...$tools): bool
    {
        return $this->role === 'admin' || ($this->role === 'tutor'
            && (bool) array_intersect($tools, $this->tutor_tools ?? self::TUTOR_TOOLS));
    }

    public const NAME_RULES = [
        'first_name' => 'required|string|max:127',
        'last_name' => 'required|string|max:127',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'email',
        'password',
        'role'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'tutor_tools' => 'array',
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function lessonAccess()
    {
        return $this->hasMany(LessonAccess::class);
    }

    public static function nameAttributes(array $data): array
    {
        return [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'name' => $data['first_name'] . ' ' . $data['last_name'],
        ];
    }

    public function requiresNameConfirmation(): bool
    {
        return array_key_exists('first_name', $this->attributes)
            && (trim((string) $this->first_name) === '' || trim((string) $this->last_name) === '');
    }

    public function requireGradeForNewTest(): void
    {
        abort_if($this->role === 'student' && !$this->studentProfile?->grade_id, 422,
            'Ask your tutor to assign your grade before starting a new test.');
    }

    public function studentProfile()
    {
        return $this->hasOne(StudentProfile::class);
    }
}
