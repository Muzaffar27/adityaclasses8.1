<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class ClassroomSocketTest extends TestCase
{
    use UsesIsolatedLearningDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareLearningDatabase();
        (require database_path('migrations/2026_12_23_000001_create_tutor_groups.php'))->up();
        (require database_path('migrations/2026_12_23_000002_create_classroom_help.php'))->up();
        config(['classroom.url' => 'wss://pilot.example.test', 'classroom.secret' => str_repeat('x', 32)]);
    }

    protected function tearDown(): void
    {
        $this->closeLearningDatabase();
        parent::tearDown();
    }

    public function test_scoped_tickets_require_membership_permission_and_joined_board(): void
    {
        $path = '/api/test-papers/socket';
        $student = User::factory()->create(['role'=>'student']);
        $tutor = User::factory()->create(['role'=>'tutor']);
        $group = DB::table('tutor_groups')->insertGetId(['name'=>'Class', 'tutor_id'=>$tutor->id]);
        DB::table('tutor_group_members')->insert(['student_id'=>$student->id,'group_id'=>$group]);
        $activity = DB::table('class_question_activity')->insertGetId([
            'student_id'=>$student->id,'type'=>'paper','attempt'=>fake()->uuid(),'number'=>1,
        ]);
        $board = DB::table('class_explanations')->insertGetId([
            'activity_id'=>$activity,'tutor_id'=>$tutor->id,'snapshot'=>'[]','state'=>'invited',
        ]);
        Sanctum::actingAs($student);
        $this->postJson($path,['board'=>$board])->assertForbidden();
        DB::table('class_explanations')->where('id',$board)->update(['state'=>'joined']);
        foreach (['s'=>$student,'t'=>$tutor] as $role=>$user) {
            Sanctum::actingAs($user);
            foreach (['g'.$group=>['group'=>$group], 'b'.$board=>['board'=>$board]] as $room=>$input) {
                $ticket = $this->postJson($path,$input)->assertOk()->json('tickets.0');
                $this->assertStringStartsWith("$room.$role.$user->id.",$ticket);
                $this->assertSame(hash_hmac('sha256',substr($ticket,0,-65),config('classroom.secret')),substr($ticket,-64));
            }
            Sanctum::actingAs(User::factory()->create(['role'=>$user->role]));
            $this->postJson($path,['board'=>$board])->assertForbidden();
            $other = $this->postJson($path,['group'=>$group]);
            if ($role==='s') $other->assertJsonCount(0,'tickets');
            else $other->assertForbidden();
        }
        $tutor->tutor_tools = [];
        Sanctum::actingAs($tutor);
        $this->postJson($path,['group'=>$group])->assertForbidden();
        Sanctum::actingAs($student);
        DB::table('tutor_group_members')->where('student_id',$student->id)->delete();
        $this->postJson($path,['board'=>$board])->assertForbidden();
        config(['classroom.secret'=>null]);
        $this->postJson($path)->assertOk()->assertJsonCount(0,'tickets');
    }
}
