<?php

namespace Tests\Feature;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use UsesIsolatedLearningDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareLearningDatabase();
        (require database_path('migrations/2026_12_23_000001_create_tutor_groups.php'))->up();
        (require database_path('migrations/2026_12_23_000003_add_tutor_tools_to_users.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->closeLearningDatabase();
        parent::tearDown();
    }

    public function test_only_admins_can_manage_other_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $path = '/api/admin/account-roles';
        $data = ['role' => 'admin', 'previous_role' => 'student', 'tutor_tools' => []];
        foreach ([$student, $tutor] as $actor) {
            Sanctum::actingAs($actor);
            $this->getJson($path)->assertForbidden();
            $this->putJson("$path/$student->id", $data)->assertForbidden();
        }
        Sanctum::actingAs($admin);
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'accounts')
            ->assertJsonMissing(['id' => $admin->id])->assertJsonPath('accounts.0.id', $tutor->id);
        $this->putJson("$path/$admin->id", $data)->assertForbidden();
        $student->createToken('old session');
        $this->putJson("$path/$student->id", $data)->assertOk()->assertJsonPath('account.role', 'admin');
        $this->assertSame(0, $student->tokens()->count());
        $this->putJson("$path/$student->id", $data)->assertStatus(409);
        Sanctum::actingAs($student->fresh());
        $this->getJson($path)->assertOk();
    }

    public function test_assign_and_remove_individual_tools_and_block_direct_requests(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $path = "/api/admin/account-roles/$student->id";
        Sanctum::actingAs($admin);
        $data = ['role' => 'tutor', 'previous_role' => 'student'];
        $this->putJson($path, $data + ['tutor_tools' => ['adminPanel']])->assertUnprocessable();
        $this->putJson($path, $data + ['tutor_tools' => ['liveClass']])->assertOk();
        Sanctum::actingAs($student->fresh());
        $this->getJson('/api/me')->assertJsonPath('user.tutor_tools', ['liveClass']);
        $this->getJson('/api/admin/tutor-groups')->assertOk();
        foreach (['admin/registrations', 'getStudents', 'admin/test-papers', 'packages/admin',
            'admin/lessons', 'admin/question-reviews/counts'] as $url) {
            $this->getJson('/api/'.$url)->assertForbidden();
        }
        Sanctum::actingAs($admin);
        $this->putJson($path, ['role' => 'tutor', 'previous_role' => 'tutor', 'tutor_tools' => []])->assertOk();
        Sanctum::actingAs($student->fresh());
        $this->getJson('/api/me')->assertJsonPath('user.tutor_tools', []);
        $this->getJson('/api/admin/tutor-groups')->assertForbidden();
    }

    public function test_existing_tutors_keep_tools_and_separate_site_editors_are_enforced(): void
    {
        $tutor = User::factory()->create(['role' => 'tutor']);
        Sanctum::actingAs($tutor);
        $this->getJson('/api/me')->assertJsonPath('user.tutor_tools', User::TUTOR_TOOLS);
        $this->getJson('/api/admin/tutor-groups')->assertOk();
        $tutor->tutor_tools = ['demoVideos'];
        $this->postJson('/api/homepage-content/save', ['footer' => []])->assertForbidden();
    }
}
