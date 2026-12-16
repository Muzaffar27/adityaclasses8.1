<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function get()
    {
        return Subject::orderBy('name', 'asc')->get();
    }

    public function add(Request $request)
    {
        $this->authorizeStaff($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('subjects')],
        ]);

        return response()->json(Subject::create($validated), 201);
    }

    public function update(Request $request, Subject $subject)
    {
        $this->authorizeStaff($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('subjects')->ignore($subject)],
        ]);

        $subject->update($validated);

        return response()->json($subject);
    }

    public function destroy(Request $request, Subject $subject)
    {
        $this->authorizeStaff($request);

        return DB::transaction(function () use ($subject) {
            $subject = Subject::query()->lockForUpdate()->findOrFail($subject->id);

            $references = [
                'lessons' => 'lessons',
                'lesson_access' => 'student access records',
                'packages' => 'packages',
                'package_items' => 'package contents',
                'assessment_batches' => 'saved assessments',
                'student_assessment_enrolments' => 'assessment enrolments',
            ];
            $usedBy = [];
            foreach ($references as $table => $label) {
                if (DB::table($table)->where('subject_id', $subject->id)->exists()) {
                    $usedBy[] = $label;
                }
            }

            if (DB::table('package_access_requests')->where('status', 'pending')
                ->whereJsonContains('subjects', ['subject_id' => $subject->id])->exists()) {
                $usedBy[] = 'pending package requests';
            }

            if ($usedBy !== []) {
                return response()->json([
                    'message' => 'This subject is used by '.implode(', ', $usedBy).' and cannot be deleted.',
                ], 409);
            }

            $subject->delete();

            return response()->noContent();
        });
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }
}
