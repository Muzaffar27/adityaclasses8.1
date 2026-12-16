<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\Lesson;
use App\Models\LessonAccess;
use App\Models\Subject;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class LessonAccessScopesTest extends TestCase
{
    use UsesIsolatedLearningDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareLearningDatabase(true);
        $this->freezeTime();
    }

    protected function tearDown(): void
    {
        $this->closeLearningDatabase();
        parent::tearDown();
    }

    public function test_latest_active_access_matches_the_previous_query_and_both_course_endpoints(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 10']);
        $lowerGrade = Grade::create(['name' => 'Grade 9']);
        $subject = Subject::create(['name' => 'Mathematics']);
        $base = ['user_id' => $student->id, 'grade_id' => $grade->id, 'subject_id' => $subject->id];
        LessonAccess::create($base + ['status' => 'accepted', 'expires_at' => null]);
        $latest = LessonAccess::create($base + ['status' => 'accepted', 'expires_at' => now()->addDay()]);
        foreach (['pending', 'refused'] as $status) {
            LessonAccess::create($base + ['status' => $status, 'expires_at' => null]);
        }
        foreach ([now(), now()->subSecond()] as $expiry) {
            LessonAccess::create($base + ['status' => 'accepted', 'expires_at' => $expiry]);
        }
        $lower = LessonAccess::create(array_replace($base, [
            'grade_id' => $lowerGrade->id, 'status' => 'accepted', 'expires_at' => null,
        ]));
        LessonAccess::create(array_replace($base, [
            'user_id' => $other->id, 'status' => 'accepted', 'expires_at' => null,
        ]));

        $previous = LessonAccess::where('user_id', $student->id)->where('status', 'accepted')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereIn('id', function ($query) use ($student) {
                $query->selectRaw('MAX(id)')->from('lesson_access')->where('user_id', $student->id)
                    ->where('status', 'accepted')
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->groupBy('subject_id', 'grade_id');
            })->orderBy('id')->pluck('id')->all();
        $this->assertSame([$latest->id, $lower->id], $previous);
        $this->assertSame($previous, LessonAccess::latestActiveForUser($student->id)->orderBy('id')->pluck('id')->all());

        Sanctum::actingAs($student);
        $courses = $this->getJson('/api/myCourses')->assertOk()->json();
        $dashboard = $this->getJson('/api/student/dashboard')->assertOk()->assertJsonPath('stats.active_courses', 2)->json('courses');
        $this->assertEqualsCanonicalizing($previous, array_column($courses, 'id'));
        $this->assertEqualsCanonicalizing($previous, array_column($dashboard, 'id'));
    }

    public function test_active_scope_keeps_existing_user_and_course_restrictions(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 10']);
        $subject = Subject::create(['name' => 'Mathematics']);
        $base = ['user_id' => $student->id, 'grade_id' => $grade->id, 'subject_id' => $subject->id];
        $eligible = LessonAccess::create($base + ['status' => 'accepted', 'expires_at' => null]);
        LessonAccess::create($base + ['status' => 'accepted', 'expires_at' => now()]);
        LessonAccess::create(array_replace($base, ['user_id' => $other->id, 'status' => 'accepted']));
        $this->assertSame([$eligible->id], LessonAccess::where($base)->active()->pluck('id')->all());
        $this->assertSame([], LessonAccess::where($base)->where('status', 'pending')->active()->pluck('id')->all());
    }

    public function test_tutor_can_leave_only_their_own_course_and_students_cannot_leave(): void
    {
        $tutor = User::factory()->create(['role' => 'tutor']);
        $student = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 10']);
        $subject = Subject::create(['name' => 'Maths']);
        $scope = ['grade_id' => $grade->id, 'subject_id' => $subject->id, 'status' => 'accepted'];
        $own = LessonAccess::create($scope + ['user_id' => $tutor->id]);
        LessonAccess::create($scope + ['user_id' => $tutor->id, 'expires_at' => now()->addDay()]);
        $other = LessonAccess::create($scope + ['user_id' => $student->id]);
        $url = "/api/myCourses/{$grade->id}/{$subject->id}";

        Sanctum::actingAs($student);
        $this->deleteJson($url)->assertForbidden();
        $this->deleteJson("/api/lesson-access/{$own->id}")->assertForbidden();
        Sanctum::actingAs($tutor);
        $this->deleteJson($url, ['user_id' => $student->id])->assertNoContent();
        $this->deleteJson($url)->assertNoContent();
        $this->getJson('/api/myCourses?grouped=1')->assertExactJson(['courses' => [], 'groups' => []]);
        $this->assertNotNull($own->fresh());
        $this->assertTrue(LessonAccess::active()->whereKey($other->id)->exists());
    }

    public function test_grade_copy_requires_a_subject_and_only_copies_its_topics(): void
    {
        $source = Grade::create(['name' => 'Grade 9']);
        $destination = Grade::create(['name' => 'Grade 10']);
        $maths = Subject::create(['name' => 'Maths']);
        $science = Subject::create(['name' => 'Science']);
        $lesson = ['grade_id' => $source->id, 'subject_id' => $maths->id, 'topic' => 'Foundations',
            'title' => 'Part 1', 'part_number' => 1, 'vimeo_url' => 'https://vimeo.com/123', 'lesson_pdf_path' => 'source.pdf'];
        Lesson::create($lesson);
        Lesson::create(array_replace($lesson, ['title' => 'Part 2', 'part_number' => 2]));
        Lesson::create(array_replace($lesson, ['subject_id' => $science->id, 'topic' => 'Lab work']));
        Lesson::create(array_replace($lesson, ['topic' => 'Existing']));
        Lesson::create(array_replace($lesson, ['grade_id' => $destination->id, 'topic' => 'Existing', 'title' => 'Keep me']));
        Lesson::create(array_replace($lesson, ['grade_id' => $destination->id, 'subject_id' => $science->id]));
        $url = '/api/admin/lessons/copy-grade-topics';
        $payload = ['source_grade_id' => $source->id, 'subject_id' => $maths->id, 'grade_id' => $destination->id];

        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->postJson($url, $payload)->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'tutor']));
        $this->postJson($url, ['grade_id' => $destination->id])->assertUnprocessable()
            ->assertJsonValidationErrors(['source_grade_id', 'subject_id']);
        $this->postJson($url, array_replace($payload, ['grade_id' => $source->id]))->assertUnprocessable();
        $this->postJson($url, $payload)->assertCreated()->assertExactJson(['copied' => 1, 'skipped' => 1]);
        $this->postJson($url, $payload)->assertCreated()->assertExactJson(['copied' => 0, 'skipped' => 2]);

        $copies = Lesson::where('grade_id', $destination->id)->get();
        $this->assertCount(4, $copies);
        $this->assertSame('Keep me', $copies->firstWhere('topic', 'Existing')->title);
        $this->assertCount(2, $copies->where('subject_id', $maths->id)->where('topic', 'Foundations'));
        $this->assertFalse($copies->contains('topic', 'Lab work'));
        $copiedLesson = $copies->where('subject_id', $maths->id)->firstWhere('topic', 'Foundations');
        $this->assertNull($copiedLesson->lesson_pdf_path);
        $this->assertSame($lesson['vimeo_url'], $copiedLesson->vimeo_url);
        $this->assertSame(4, Lesson::where('grade_id', $source->id)->count());
    }
}
