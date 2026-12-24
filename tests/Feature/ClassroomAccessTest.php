<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\Lesson;
use App\Models\LessonAccess;
use App\Models\Package;
use App\Models\PackageAccessRequest;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class ClassroomAccessTest extends TestCase
{
    use UsesIsolatedLearningDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareLearningDatabase(true);
        $this->freezeTime();
        (require database_path('migrations/2026_04_16_161656_create_package_table.php'))->up();
        (require database_path('migrations/2026_04_16_161737_create_package_items_table.php'))->up();
        (require database_path('migrations/2026_11_29_000002_add_whole_package_pricing.php'))->up();
        (require database_path('migrations/2026_11_29_000003_add_my_courses_package_display.php'))->up();
        (require database_path('migrations/2026_12_14_000002_add_classroom_package_requests.php'))->up();
        (require database_path('migrations/2026_12_14_000004_add_package_request_origin.php'))->up();
        Schema::table('packages', function (Blueprint $table) {
            $table->decimal('three_month_price', 10, 2)->default(500);
            $table->decimal('six_month_price', 10, 2)->default(850);
        });
        (require database_path('migrations/2026_12_18_000001_create_store_subject_requests.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->closeLearningDatabase();
        parent::tearDown();
    }

    public function test_online_store_history_preserves_repeated_requests_and_separates_years(): void
    {
        $student = User::factory()->create(['role' => 'student', 'name' => 'History Student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $maths = Subject::create(['name' => 'Maths']);
        $science = Subject::create(['name' => 'Science']);
        $package = Package::create(['name' => 'Maths', 'grade_id' => $grade->id, 'subject_id' => $maths->id]);
        $item = $package->items()->create(['subject_id' => $maths->id, 'grade_id' => $grade->id, 'price' => 250, 'type' => 'subject']);
        $bundle = Package::create(['name' => 'Science bundle', 'grade_id' => $grade->id, 'subject_id' => $science->id, 'whole_package' => true]);
        $bundle->items()->create(['subject_id' => $science->id, 'type' => 'subject']);
        $input = ['package_id' => $package->id, 'package_item_id' => $item->id, 'duration_months' => 3];
        $url = '/api/lesson-access/store-history';

        $this->travelTo(\Illuminate\Support\Carbon::parse('2025-01-10 10:00:00'));
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs($student);
        $this->getJson($url)->assertForbidden();
        $this->postJson('/api/lesson-access/request', $input)->assertOk();
        $this->postJson('/api/lesson-access/request', $input)->assertOk();
        $access = LessonAccess::where('source', 'store')->firstOrFail();
        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/accept', ['id' => $access->id, 'source' => 'store'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'accepted');

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-02-10 10:00:00'));
        Sanctum::actingAs($student);
        $this->postJson('/api/lesson-access/request', $input)->assertOk();
        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/refuse', ['id' => $access->id, 'source' => 'store'])->assertOk();
        Sanctum::actingAs($student);
        $this->postJson('/api/lesson-access/request', $input)->assertOk();
        $this->postJson('/api/package-access/request', ['package_id' => $bundle->id, 'duration_months' => 3])->assertOk();
        Sanctum::actingAs($tutor);
        $this->patchJson('/api/lesson-access/'.$access->id.'/source', ['source' => 'classroom'])->assertOk();
        $this->postJson('/api/lesson-access/accept', ['id' => $access->id, 'source' => 'classroom'])->assertOk();
        $packageRequest = PackageAccessRequest::where('source', 'store')->firstOrFail();
        $this->putJson('/api/package-access/requests/'.$packageRequest->id, ['status' => 'accepted'])->assertOk();

        $response = $this->getJson($url)->assertOk()->assertJsonPath('meta.year', 2026)
            ->assertJsonPath('meta.years', [2026, 2025])->assertJsonPath('meta.total', 3);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $rows = collect($response->json('data'));
        $this->assertCount(1, $rows->where('kind', 'package'));
        $this->assertCount(1, $rows->where('status', 'refused'));
        $this->assertCount(1, $rows->where('source', 'classroom')->where('status', 'accepted'));
        $this->getJson($url.'?year=2025')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'accepted');
        $this->getJson($url.'?search=SCIENCE')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kind', 'package');
        $this->getJson($url.'?year=2027')->assertUnprocessable();

        // A later classroom request does not appear in the Store history.
        $classroomOnly = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($classroomOnly);
        $this->postJson('/api/classroom-access/request', ['package_id' => $bundle->id])->assertOk();
        Sanctum::actingAs($tutor);
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function test_staff_release_is_shared_and_store_approval_replaces_classroom_access(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $classmate = User::factory()->create(['role' => 'student']);
        $online = User::factory()->create(['role' => 'student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Maths']);
        $otherGrade = Grade::create(['name' => 'Grade 9']);
        $course = ['grade_id' => $grade->id, 'subject_id' => $subject->id];
        $first = Lesson::create($course + ['topic' => '1. Fractions', 'title' => 'Fractions', 'vimeo_url' => 'https://vimeo.com/1']);
        $later = Lesson::create($course + ['topic' => '2. Decimals', 'title' => 'Decimals', 'vimeo_url' => 'https://vimeo.com/2']);
        $last = Lesson::create($course + ['topic' => '10. Percentages', 'title' => 'Percentages', 'vimeo_url' => 'https://vimeo.com/10']);
        Lesson::create(['grade_id' => $otherGrade->id, 'subject_id' => $subject->id, 'topic' => $first->topic, 'title' => 'Other grade first topic']);
        Lesson::create(['grade_id' => $otherGrade->id, 'subject_id' => $subject->id, 'topic' => $later->topic, 'title' => 'Other grade second topic']);

        $package = Package::create(['name' => 'Maths', 'grade_id' => $grade->id, 'subject_id' => $subject->id]);
        $item = $package->items()->create($course + ['price' => 250, 'type' => 'subject']);
        $otherPackage = Package::create(['name' => 'Maths for Grade 9', 'grade_id' => $otherGrade->id, 'subject_id' => $subject->id]);
        $otherPackage->items()->create(['grade_id' => $otherGrade->id, 'subject_id' => $subject->id, 'type' => 'subject']);
        $request = ['package_id' => $package->id, 'item_ids' => [$item->id], 'duration_months' => 6];
        $release = "/api/classroom-access/courses/{$grade->id}/{$subject->id}/topics";
        $lessons = '/api/lessons?'.http_build_query($course);

        $this->postJson('/api/classroom-access/request', $request)->assertUnauthorized();
        Sanctum::actingAs($student);
        $this->getJson('/api/classroom-access/catalog')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.grade_name', 'Grade 8')->assertJsonPath('1.items.0.grade_name', 'Grade 9');
        $this->getJson('/api/classroom-access/catalog?grade_id='.$grade->id)->assertOk()->assertJsonCount(1)->assertJsonPath('0.items.0.subject', 'Maths')
            ->assertJsonMissingPath('0.base_price')->assertJsonMissingPath('0.items.0.price');
        $this->getJson('/api/lesson-access/list_request')->assertForbidden();
        $this->postJson($release, ['topic' => $later->topic])->assertForbidden();
        $this->putJson($release, ['topic' => $later->topic, 'visible' => true])->assertForbidden();
        $this->getJson('/api/lessons/all')->assertForbidden();
        $this->getJson('/api/admin/lessons')->assertForbidden();
        $this->postJson('/api/admin/lessons/rename-topic', [
            'lesson_ids' => [$later->id], 'old_topic' => $later->topic, 'new_topic' => $first->topic,
        ])->assertForbidden();
        $this->postJson('/api/classroom-access/request', array_replace($request, ['item_ids' => [999]]))->assertUnprocessable();
        $this->postJson('/api/classroom-access/request', $request + ['user_id' => $online->id, 'source' => 'store'])->assertOk();
        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        $this->assertSame(1, LessonAccess::where('source', 'classroom')->count());
        $this->getJson($lessons)->assertOk()->assertJsonPath('access.status', 'pending')->assertJsonPath('lessons.0.vimeo_url', null);

        Sanctum::actingAs($classmate);
        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        LessonAccess::create(['user_id' => $classmate->id, 'grade_id' => $otherGrade->id, 'subject_id' => $subject->id, 'source' => 'classroom', 'status' => 'accepted']);
        LessonAccess::create($course + ['user_id' => $online->id, 'status' => 'accepted']);
        LessonAccess::create($course + ['user_id' => $student->id, 'status' => 'pending']);

        Sanctum::actingAs($tutor);
        $this->getJson('/api/classroom-access/catalog?grade_id='.$grade->id)->assertOk()->assertJsonPath('0.items.0.subject', 'Maths');
        $pending = $this->getJson('/api/lesson-access/list_request')->assertOk()->assertJsonCount(3)->json();
        $classroom = collect($pending)->where('source', 'classroom');
        $store = collect($pending)->firstWhere('source', 'store');
        $this->postJson('/api/lesson-access/accept-multiple', ['ids' => $classroom->pluck('id')->all()])->assertOk();
        $this->assertDatabaseHas('lesson_access', ['id' => $store['id'], 'status' => 'pending']);
        $this->getJson($release)->assertOk()->assertJsonPath('0.visible', true)->assertJsonPath('1.visible', false);
        $lessonRows = collect($this->getJson('/api/lessons/all')->assertOk()->json())->keyBy('id');
        $this->assertSame(['name' => $first->topic, 'visible' => true, 'first' => true], $lessonRows[$first->id]['classroom_topic']);
        $this->assertSame(['name' => $later->topic, 'visible' => false, 'first' => false], $lessonRows[$later->id]['classroom_topic']);
        $this->putJson($release, ['topic' => $first->topic, 'visible' => false])->assertUnprocessable();

        Sanctum::actingAs($student);
        $this->getJson($lessons)->assertOk()->assertJsonCount(1, 'lessons')->assertJsonPath('lessons.0.id', $first->id);
        $this->getJson('/api/student/dashboard')->assertOk()->assertJsonPath('courses.0.lesson_count', 1);
        $this->getJson("/api/lessons/{$later->id}/pdf/lesson")->assertForbidden();
        $this->getJson("/api/lesson-progress/{$later->id}")->assertForbidden();
        Sanctum::actingAs($online);
        $this->getJson($lessons)->assertOk()->assertJsonCount(3, 'lessons')->assertJsonPath('lessons.2.id', $last->id);

        Sanctum::actingAs($tutor);
        $this->postJson($release, ['topic' => 'Unknown'])->assertUnprocessable();
        $this->postJson($release, ['topic' => $later->topic])->assertNoContent();
        $this->postJson($release, ['topic' => $later->topic])->assertNoContent();
        $this->getJson("/api/classroom-access/courses/{$otherGrade->id}/{$subject->id}/topics")->assertOk()
            ->assertJsonPath('0.visible', true)->assertJsonPath('1.visible', false);

        foreach ([$student, $classmate] as $member) {
            Sanctum::actingAs($member);
            $this->getJson($lessons)->assertOk()->assertJsonCount(2, 'lessons')->assertJsonPath('lessons.1.id', $later->id);
            $this->getJson("/api/lesson-progress/{$later->id}")->assertOk();
            $this->getJson("/api/lesson-progress/{$last->id}")->assertForbidden();
        }

        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/accept', ['id' => $store['id']])->assertOk();
        $this->assertSame(['store'], LessonAccess::forCourse($student->id, $grade->id, $subject->id)->active()->pluck('source')->all());
        $this->assertDatabaseHas('lesson_access', ['user_id' => $student->id, 'source' => 'classroom', 'status' => 'accepted']);
        Sanctum::actingAs($student);
        $this->getJson($lessons)->assertOk()->assertJsonCount(3, 'lessons');
        LessonAccess::whereKey($store['id'])->update(['expires_at' => now()]);
        $this->getJson($lessons)->assertOk()->assertJsonPath('access.has_access', false);

        Sanctum::actingAs($tutor);
        $this->putJson($release, ['topic' => $later->topic, 'visible' => false])->assertOk()->assertJsonPath('visible', false);
        Sanctum::actingAs($student);
        $this->getJson($lessons)->assertOk()->assertJsonPath('access.has_access', false);
        $this->getJson("/api/lesson-progress/{$later->id}")->assertForbidden();
        Sanctum::actingAs($online);
        $this->getJson($lessons)->assertOk()->assertJsonCount(3, 'lessons');
        Sanctum::actingAs($tutor);
        $this->putJson($release, ['topic' => $later->topic, 'visible' => true])->assertOk()->assertJsonPath('visible', true);
        Sanctum::actingAs($classmate);
        $this->getJson($lessons)->assertOk()->assertJsonCount(2, 'lessons');
    }

    public function test_store_upgrade_keeps_classroom_access_until_approval_and_cannot_be_downgraded(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Maths']);
        $course = ['grade_id' => $grade->id, 'subject_id' => $subject->id];
        $package = Package::create($course + ['name' => 'Maths']);
        $item = $package->items()->create($course + ['price' => 250, 'type' => 'subject']);
        $scope = $course + ['user_id' => $student->id];
        $classroom = LessonAccess::create($scope + ['source' => 'classroom', 'status' => 'accepted', 'expires_at' => now()->addYear()]);
        $input = ['package_id' => $package->id, 'package_item_id' => $item->id, 'duration_months' => 3];

        Sanctum::actingAs($student);
        $this->postJson('/api/lesson-access/request', $input)->assertOk();
        $store = LessonAccess::where($scope)->where('source', 'store')->firstOrFail();
        $this->assertTrue($classroom->expires_at->isFuture());
        $this->assertSame('pending', $store->status);
        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/refuse', ['id' => $store->id, 'source' => 'store'])->assertOk();
        $this->assertTrue($classroom->fresh()->expires_at->isFuture());

        Sanctum::actingAs($student);
        $this->postJson('/api/lesson-access/request', $input)->assertOk();
        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/accept', ['id' => $store->id, 'source' => 'store'])->assertOk();
        $this->assertSame(['store'], LessonAccess::where($scope)->active()->pluck('source')->all());
        Sanctum::actingAs($student);
        $this->postJson('/api/classroom-access/request', ['package_id' => $package->id, 'item_ids' => [$item->id]])->assertOk();
        $this->assertFalse(LessonAccess::where($scope)->where('source', 'classroom')->where('status', 'pending')->exists());
        $pending = LessonAccess::create($scope + ['source' => 'classroom', 'expires_at' => now()->addYear()]);
        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/accept', ['id' => $pending->id, 'source' => 'classroom'])->assertConflict();
        $this->assertSame(['store'], LessonAccess::where($scope)->active()->pluck('source')->all());
    }

    public function test_whole_package_requests_keep_their_source_and_use_the_existing_package_approval(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-18 10:00:00'));
        $student = User::factory()->create(['role' => 'student']);
        $admin = User::factory()->create(['role' => 'admin']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Maths']);
        $package = Package::create(['name' => 'Bundle', 'grade_id' => $grade->id, 'subject_id' => $subject->id, 'whole_package' => true]);
        $package->items()->create(['subject_id' => $subject->id, 'type' => 'subject']);
        $request = ['package_id' => $package->id, 'duration_months' => 3];

        Sanctum::actingAs($student);
        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        $this->postJson('/api/package-access/request', $request)->assertOk();
        Sanctum::actingAs($admin);
        $this->getJson('/api/classroom-access/catalog?grade_id='.$grade->id)->assertOk()->assertJsonPath('0.whole_package', true);
        $requests = collect($this->getJson('/api/package-access/requests')->assertOk()->assertJsonCount(2)->json())->keyBy('source');
        $this->assertSame('0.00', $requests['classroom']['requested_price']);
        $this->assertSame('2027-11-30 23:59:59', PackageAccessRequest::find($requests['classroom']['id'])->expires_at->toDateTimeString());
        $this->assertSame('500.00', $requests['store']['requested_price']);
        $this->putJson('/api/package-access/requests/'.$requests['classroom']['id'], ['status' => 'accepted'])->assertOk();
        $this->assertDatabaseHas('lesson_access', ['user_id' => $student->id, 'source' => 'classroom', 'status' => 'accepted']);
        $this->assertSame('2027-11-30 23:59:59', LessonAccess::where('source', 'classroom')->firstOrFail()->expires_at->toDateTimeString());
        $this->assertDatabaseHas('package_access_requests', ['id' => $requests['store']['id'], 'status' => 'pending']);
        $this->putJson('/api/package-access/requests/'.$requests['store']['id'], ['status' => 'accepted'])->assertOk();
        $this->assertDatabaseHas('lesson_access', ['user_id' => $student->id, 'source' => 'store', 'status' => 'accepted']);
        $this->assertSame(['store'], LessonAccess::forCourse($student->id, $grade->id, $subject->id)->active()->pluck('source')->all());
    }

    public function test_tutors_and_admins_can_submit_classroom_requests_for_their_own_accounts(): void
    {
        $tutor = User::factory()->create(['role' => 'tutor']);
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Maths']);
        $course = ['grade_id' => $grade->id, 'subject_id' => $subject->id];
        $package = Package::create($course + ['name' => 'Maths']);
        $item = $package->items()->create($course + ['type' => 'subject']);
        $input = ['package_id' => $package->id, 'item_ids' => [$item->id], 'duration_months' => 3, 'user_id' => $student->id];

        Sanctum::actingAs($tutor);
        $this->postJson('/api/classroom-access/request', $input)->assertOk();
        $this->getJson('/api/lesson-access/list_request')->assertOk()->assertJsonPath('0.student_id', $tutor->id)
            ->assertJsonPath('0.source', 'classroom');

        $package->update(['whole_package' => true]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/classroom-access/request', $input)->assertOk();
        $this->getJson('/api/package-access/requests')->assertOk()->assertJsonPath('0.user_id', $admin->id)
            ->assertJsonPath('0.source', 'classroom');

        $this->assertDatabaseMissing('lesson_access', ['user_id' => $student->id]);
        $this->assertDatabaseMissing('package_access_requests', ['user_id' => $student->id]);
    }

    public function test_one_request_accepts_subjects_from_multiple_packages_and_a_complete_bundle(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $maths = Subject::create(['name' => 'Maths']);
        $english = Subject::create(['name' => 'English']);
        $science = Subject::create(['name' => 'Science']);
        $first = Package::create(['name' => 'Maths', 'grade_id' => $grade->id, 'subject_id' => $maths->id]);
        $second = Package::create(['name' => 'English', 'grade_id' => $grade->id, 'subject_id' => $english->id]);
        $bundle = Package::create(['name' => 'Science bundle', 'grade_id' => $grade->id, 'subject_id' => $science->id, 'whole_package' => true]);
        $mathsItem = $first->items()->create(['subject_id' => $maths->id, 'type' => 'subject']);
        $englishItem = $second->items()->create(['subject_id' => $english->id, 'type' => 'subject']);
        $bundle->items()->create(['subject_id' => $science->id, 'type' => 'subject']);

        Sanctum::actingAs($student);
        $request = [
            'duration_months' => 6,
            'selections' => [
                ['package_id' => $first->id, 'item_ids' => [$mathsItem->id]],
                ['package_id' => $bundle->id],
                ['package_id' => $second->id, 'item_ids' => [$englishItem->id]],
            ],
        ];
        $invalid = $request;
        $invalid['selections'][2]['item_ids'] = [99999];
        $this->postJson('/api/classroom-access/request', $invalid)->assertUnprocessable();
        $this->assertDatabaseCount('lesson_access', 0);
        $this->assertDatabaseCount('package_access_requests', 0);

        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        $this->assertDatabaseCount('lesson_access', 2);
        $this->assertDatabaseCount('package_access_requests', 1);
        foreach ([$maths, $english] as $subject) {
            $this->assertDatabaseHas('lesson_access', [
                'user_id' => $student->id, 'subject_id' => $subject->id, 'source' => 'classroom',
                'status' => 'pending', 'duration_months' => 0, 'requested_price' => 0,
            ]);
        }
        $this->assertDatabaseHas('package_access_requests', [
            'user_id' => $student->id, 'package_id' => $bundle->id, 'source' => 'classroom',
            'status' => 'pending', 'duration_months' => 0, 'requested_price' => 0,
        ]);
    }

    public function test_each_selected_subject_uses_the_school_year_end_through_approval(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-15 10:00:00'));
        $student = User::factory()->create(['role' => 'student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $maths = Subject::create(['name' => 'Maths']);
        $english = Subject::create(['name' => 'English']);
        $package = Package::create(['name' => 'Core subjects', 'grade_id' => $grade->id, 'subject_id' => $maths->id]);
        $mathsItem = $package->items()->create(['subject_id' => $maths->id, 'type' => 'subject']);
        $englishItem = $package->items()->create(['subject_id' => $english->id, 'type' => 'subject']);

        Sanctum::actingAs($student);
        $request = ['selections' => [
            ['package_id' => $package->id, 'item_ids' => [$mathsItem->id], 'duration_months' => 3],
            ['package_id' => $package->id, 'item_ids' => [$englishItem->id], 'duration_months' => 12],
        ]];

        unset($request['selections'][1]['duration_months']);

        $this->postJson('/api/classroom-access/request', $request)->assertOk();
        $pending = LessonAccess::where('user_id', $student->id)->get()->keyBy('subject_id');
        $this->assertSame([0, 0], [(int) $pending[$maths->id]->duration_months, (int) $pending[$english->id]->duration_months]);

        $this->travel(1)->month();
        Sanctum::actingAs($tutor);
        $this->postJson('/api/lesson-access/accept-multiple', ['ids' => $pending->pluck('id')->all()])->assertOk();
        $this->assertSame('2026-11-30 23:59:59', $pending[$maths->id]->fresh()->expires_at->toDateTimeString());
        $this->assertSame('2026-11-30 23:59:59', $pending[$english->id]->fresh()->expires_at->toDateTimeString());
    }

    public function test_staff_can_move_pending_subject_requests_without_changing_the_term_or_submitted_price(): void
    {
        $tutor = User::factory()->create(['role' => 'tutor']);
        $student = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Maths']);
        $scope = ['user_id' => $student->id, 'grade_id' => $grade->id, 'subject_id' => $subject->id];
        $access = LessonAccess::create($scope + ['duration_months' => 6, 'requested_price' => 1000]);
        $url = '/api/lesson-access/'.$access->id.'/source';

        Sanctum::actingAs($student);
        $this->patchJson($url, ['source' => 'classroom'])->assertForbidden();

        Sanctum::actingAs($tutor);
        $this->patchJson($url, ['source' => 'classroom'])->assertOk()->assertJsonPath('submitted_source', 'store');
        $this->patchJson($url, ['source' => 'classroom'])->assertOk()->assertJsonPath('source', 'classroom');
        $this->assertDatabaseHas('lesson_access', ['id' => $access->id, 'status' => 'pending', 'source' => 'classroom', 'duration_months' => 6, 'requested_price' => 1000]);
        $this->postJson('/api/lesson-access/accept-multiple', ['ids' => [$access->id], 'source' => 'store'])->assertConflict();
        $this->postJson('/api/lesson-access/refuse', ['id' => $access->id, 'source' => 'store'])->assertConflict();
        $this->patchJson($url, ['source' => 'store'])->assertOk()->assertJsonPath('source', 'store');

        $other = LessonAccess::create($scope + ['source' => 'classroom', 'status' => 'accepted']);
        $this->patchJson($url, ['source' => 'classroom'])->assertConflict();
        $this->patchJson('/api/lesson-access/'.$other->id.'/source', ['source' => 'store'])->assertConflict();
        $this->assertDatabaseHas('lesson_access', ['id' => $access->id, 'source' => 'store', 'status' => 'pending']);
        $this->patchJson($url, ['source' => 'store', 'duration_months' => 13])->assertUnprocessable();
        $this->patchJson($url, ['source' => 'store', 'duration_months' => 2])->assertOk()->assertJsonPath('duration_months', 2);
        $this->postJson('/api/lesson-access/accept-multiple', ['ids' => [$access->id], 'source' => 'store'])->assertOk();
        $this->assertEquals(now()->addMonths(2)->toDateTimeString(), $access->fresh()->expires_at->toDateTimeString());
    }

    public function test_staff_can_move_a_package_request_without_creating_a_duplicate_or_a_store_price(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $admin = User::factory()->create(['role' => 'admin']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Science']);
        $package = Package::create(['name' => 'Science bundle', 'grade_id' => $grade->id, 'subject_id' => $subject->id, 'whole_package' => true]);
        $package->items()->create(['subject_id' => $subject->id, 'type' => 'subject']);
        $input = ['package_id' => $package->id, 'duration_months' => 6];

        Sanctum::actingAs($student);
        $this->postJson('/api/classroom-access/request', $input)->assertOk();
        $this->postJson('/api/package-access/request', $input)->assertOk();
        $classroom = PackageAccessRequest::where('source', 'classroom')->firstOrFail();
        $store = PackageAccessRequest::where('source', 'store')->firstOrFail();
        $url = '/api/package-access/requests/'.$classroom->id;
        $this->patchJson($url.'/source', ['source' => 'store'])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->patchJson($url.'/source', ['source' => 'store'])->assertConflict();
        $this->putJson('/api/package-access/requests/'.$store->id, ['status' => 'refused'])->assertOk();
        $this->patchJson($url.'/source', ['source' => 'store'])->assertOk()->assertJsonPath('submitted_source', 'classroom');
        $this->assertDatabaseHas('package_access_requests', ['id' => $classroom->id, 'status' => 'pending', 'source' => 'store', 'duration_months' => 0, 'requested_price' => 0]);
        $this->assertDatabaseCount('lesson_access', 0);
        $this->patchJson($url.'/source', ['source' => 'store', 'duration_months' => 4])->assertOk()
            ->assertJsonPath('duration_months', 4)->assertJsonPath('expires_at', null);
        $this->putJson($url, ['status' => 'accepted', 'source' => 'classroom'])->assertConflict();
        $this->putJson($url, ['status' => 'accepted', 'source' => 'store'])->assertOk();
        $this->assertDatabaseHas('lesson_access', ['user_id' => $student->id, 'source' => 'store', 'status' => 'accepted']);
        $this->assertEquals(now()->addMonths(4)->toDateTimeString(), $classroom->fresh()->expires_at->toDateTimeString());
    }

    public function test_the_staff_directory_includes_all_roles_without_expanding_the_student_list_api_default(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $admin = User::factory()->create(['role' => 'admin']);
        $directory = '/api/getStudents?include_staff=1';
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Maths']);
        $course = ['grade_id' => $grade->id, 'subject_id' => $subject->id];
        $package = Package::create($course + ['name' => 'Maths package']);
        $package->items()->create($course + ['price' => 250, 'type' => 'subject']);
        LessonAccess::create($course + ['user_id' => $tutor->id, 'status' => 'accepted', 'source' => LessonAccess::CLASSROOM]);
        LessonAccess::create($course + ['user_id' => $admin->id, 'status' => 'accepted', 'source' => LessonAccess::STORE]);

        Sanctum::actingAs($student);
        $this->getJson($directory)->assertForbidden();

        foreach ([$tutor, $admin] as $staff) {
            Sanctum::actingAs($staff);
            $this->getJson('/api/getStudents')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $student->id);
            $response = $this->getJson($directory)->assertOk()->assertJsonCount(3);
            $rows = collect($response->json())->keyBy('role');
            $this->assertArrayHasKey('student_profile', $rows['student']);
            $this->assertArrayNotHasKey('student_profile', $rows['tutor']);
            $this->assertCount(1, $rows['admin']['lesson_access']);
            $this->assertSame('Full package', $rows['admin']['package_access'][0]['access_label']);
            $this->assertSame('In-class', $rows['tutor']['package_access'][0]['access_label']);
            $this->assertArrayNotHasKey('password', $rows['admin']);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }

        Sanctum::actingAs($tutor);
        $this->postJson('/api/students/'.$admin->id.'/reset-password')->assertNotFound();
        $this->putJson('/api/students/'.$admin->id.'/profile', [])->assertNotFound();
    }

    public function test_staff_opening_their_enrolled_course_follow_classroom_topic_visibility(): void
    {
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Mathematics']);
        $course = ['grade_id' => $grade->id, 'subject_id' => $subject->id];
        $first = Lesson::create($course + ['topic' => '1. Fractions', 'title' => 'Adding fractions']);
        $later = Lesson::create($course + ['topic' => '2. Decimals', 'title' => 'Adding decimals']);
        $lessons = '/api/lessons?'.http_build_query($course);

        foreach (['tutor', 'admin'] as $role) {
            $staff = User::factory()->create(['role' => $role]);
            $grant = $course + ['user_id' => $staff->id, 'status' => 'accepted'];
            LessonAccess::create($grant + ['source' => LessonAccess::CLASSROOM]);

            Sanctum::actingAs($staff);
            $this->getJson($lessons)->assertOk()->assertJsonPath('access.has_access', true)
                ->assertJsonCount(1, 'lessons')->assertJsonPath('lessons.0.id', $first->id);
            $this->getJson('/api/lessons/all')->assertOk()->assertJsonCount(2);

            LessonAccess::create($grant + ['source' => LessonAccess::STORE]);
            $this->getJson($lessons)->assertOk()->assertJsonCount(2, 'lessons')->assertJsonPath('lessons.1.id', $later->id);
        }
    }
}
