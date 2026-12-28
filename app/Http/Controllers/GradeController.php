<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use Illuminate\Http\Request;

class GradeController extends Controller
{
    public function classes()
    {
        return Grade::get(['id', 'name'])->sortBy('name', SORT_NATURAL)->values();
    }

    public function get(Request $request)
    {
        return $this->availableGrades($request->query('subject_id'));
    }

    public function availableGrades($subjectId = null)
    {

        return Grade::query()
            ->when($subjectId, function ($q) use ($subjectId) {
                $q->whereHas('lessons', fn($l) => $l->where('subject_id', $subjectId));
            })
            ->withCount([
                'lessons as lessons_count' => fn($q) =>
                $subjectId ? $q->where('subject_id', $subjectId) : $q
            ])
            ->having('lessons_count', '>', 0)
            ->orderByRaw('CAST(SUBSTRING(name, 7) AS UNSIGNED)')
            ->get();
    }

    public function add(Request $request)
    {
        // 1. Validate
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:grades,name'
        ]);

        // 2. Create
        $grade = Grade::create([
            'name' => $validated['name']
        ]);

        // 3. Return
        return response()->json($grade, 201);
    }
}
