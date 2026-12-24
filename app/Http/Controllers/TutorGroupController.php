<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LiveTestProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TutorGroupController extends Controller
{
    private function owner(Request $request): int
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        return $request->user()->id;
    }

    private function students()
    {
        return DB::table('users as u')->leftJoin('student_profiles as p', 'p.user_id', 'u.id')
            ->where('u.role', 'student')->orderBy('u.name')->orderBy('u.id');
    }

    public function index(Request $request)
    {
        $owner = $this->owner($request);
        $groups = DB::table('tutor_groups')->where('tutor_id', $owner)->orderBy('name')->get(['id', 'name']);
        $members = DB::table('tutor_group_members')->whereIn('group_id', $groups->pluck('id'))->get()->groupBy('group_id');
        foreach ($groups as $group) {
            $group->student_ids = $members->get($group->id, collect())->pluck('student_id');
        }

        return response()->json([
            'groups' => $groups,
            'students' => $this->students()->get(['u.id', 'u.name', 'p.grade_id']),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function selectedStudents(Request $request, array $rules): array
    {
        return $request->validate($rules + [
            'student_ids' => 'present|array|max:500',
            'student_ids.*' => 'required|integer|min:1|distinct',
        ]);
    }

    public function assignGrade(Request $request)
    {
        $this->owner($request);
        $data = $this->selectedStudents($request, [
            'grade_id' => 'required|integer|exists:grades,id',
            'student_ids' => 'required|array|min:1|max:500',
        ]);
        DB::transaction(function () use ($data) {
            $ids = User::where('role', 'student')->whereKey($data['student_ids'])->orderBy('id')->lockForUpdate()->pluck('id');
            $profiles = DB::table('student_profiles')->whereIn('user_id', $ids)->lockForUpdate()->get();
            if ($ids->count() !== count($data['student_ids']) || $profiles->whereNotNull('grade_id')->isNotEmpty()) {
                throw ValidationException::withMessages(['student_ids' => 'Select only students without a grade. Refresh to check recent changes.']);
            }
            $rows = $ids->map(fn ($id) => ['user_id' => $id, 'grade_id' => $data['grade_id'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('student_profiles')->upsert($rows->all(), ['user_id'], ['grade_id', 'updated_at']);
        }, 3);
        return response()->noContent();
    }

    public function save(Request $request, ?int $group = null)
    {
        $owner = $this->owner($request);
        $unique = Rule::unique('tutor_groups')->where('tutor_id', $owner);
        if ($group) $unique->ignore($group);
        $data = $this->selectedStudents($request, ['name' => ['required', 'string', 'max:100', $unique]]);
        $id = DB::transaction(function () use ($owner, $group, $data) {
            $fields = ['name' => $data['name'], 'updated_at' => now()];
            if ($group) {
                $owned = DB::table('tutor_groups')->where('tutor_id', $owner)->where('id', $group);
                abort_unless($owned->lockForUpdate()->first(), 404);
                $owned->update($fields);
            } else {
                $group = DB::table('tutor_groups')->insertGetId($fields + ['tutor_id' => $owner, 'created_at' => now()]);
            }
            $ids = $data['student_ids'];
            $eligible = $this->students()->whereIn('u.id', $ids)->whereNotNull('p.grade_id')->lockForUpdate()->pluck('u.id');
            if ($eligible->count() !== count($ids)) {
                throw ValidationException::withMessages(['student_ids' => 'Each group member must be a student with an assigned grade.']);
            }
            DB::table('tutor_group_members')->where('group_id', $group)->whereNotIn('student_id', $ids)->delete();
            DB::table('tutor_group_members')->insertOrIgnore($eligible->map(fn ($id) => [
                'group_id' => $group, 'student_id' => $id,
            ])->all());
            return $group;
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function progress(Request $request, int $group, LiveTestProgress $live)
    {
        $owner = $this->owner($request);
        abort_unless(DB::table('tutor_groups')->where('tutor_id', $owner)->where('id', $group)->exists(), 404);
        $students = $this->students()->join('tutor_group_members as m', 'm.student_id', 'u.id')
            ->where('m.group_id', $group)->whereNotNull('p.grade_id')->get(['u.id', 'u.name', 'p.grade_id']);

        return response()->json(['students' => $live->roster($students, $owner)])->header('Cache-Control', 'private, no-store');
    }

    public function presence(Request $request, LiveTestProgress $live)
    {
        $student = $request->user();
        abort_unless($student->role === 'student', 403);
        $data = $request->validate([
            'type' => 'required|in:paper,practice', 'id' => 'required|uuid', 'question' => 'required|integer|min:1',
        ]);
        $grouped = $live->record($student->id, $data['type'], $data['id'], $data['question'], $request->boolean('paused'));
        if ($request->boolean('classroom')) {
            return response()->json(['grouped' => $grouped, 'items' => $grouped
                ? app(\App\Services\ClassroomHelp::class)->summary($student->id, $data['type'], $data['id']) : []])
                ->header('Cache-Control', 'private, no-store');
        }
        return response()->noContent();
    }
}
