<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\Lesson;
use Illuminate\Http\Request;
use App\Models\LessonAccess;
use App\Models\PackageAccessRequest;
use App\Models\LessonProgress;
use App\Services\ClassroomTopicAccess;
use App\Services\LessonProgressService;
use App\Services\StudentLearningActivityService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LessonController extends Controller
{

    public function all(Request $request, ClassroomTopicAccess $classroom)
    {
        $this->ensureTutor($request);

        $lessons = Lesson::with(['grade', 'subject'])
            ->orderBy('topic')
            ->get();
        $classroom->annotateLessons($lessons);

        return response()->json($lessons, 200, ['Cache-Control' => 'private, no-store']);
    }

    // LIST
    public function index(Request $request)
    {
        $this->ensureTutor($request);

        return Lesson::with(['grade', 'subject'])
            ->when($request->grade_id, fn($q) => $q->where('grade_id', $request->grade_id))
            ->when($request->subject_id, fn($q) => $q->where('subject_id', $request->subject_id))
            ->get();
    }

    // CREATE
    public function store(Request $request)
    {
        $this->ensureTutor($request);
        $validated = $request->validate([
            'grade_id' => 'required',
            'subject_id' => 'required',
            'title' => 'required',
            'topic' => 'nullable',
            'sub_topic' => 'nullable',
            'part_number' => 'nullable',
            'description' => 'nullable',
            'vimeo_url' => 'nullable|string',
            'answer_vimeo_url' => 'nullable',
            'duration' => 'nullable',
            'is_active' => 'sometimes|boolean',
            'material_type' => 'required_with:material_pdf|in:lesson,question,question2',
            'material_pdf' => 'required_with:material_type|file|mimes:pdf|max:20480',
        ]);

        $this->ensureLessonMaterial($validated['vimeo_url'] ?? null, $request->hasFile('material_pdf'));
        if (!$request->hasFile('material_pdf')) {
            return Lesson::create($validated);
        }

        $type = $validated['material_type'];
        unset($validated['material_type'], $validated['material_pdf']);
        $path = null;
        try {
            return DB::transaction(function () use ($request, $validated, $type, &$path) {
                $lesson = Lesson::create($validated);
                $path = $request->file('material_pdf')->storeAs(
                    'lesson-pdfs/' . $lesson->id,
                    $type . '-' . Str::uuid() . '.pdf',
                    'local'
                );
                if (!$path) {
                    throw ValidationException::withMessages(['material_pdf' => 'Could not store this PDF.']);
                }
                $lesson->update([$this->pdfField($type) => $path]);

                return $lesson;
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    // UPDATE
    public function update(Request $request, Lesson $lesson)
    {
        $this->ensureTutor($request);
        $request->validate(['vimeo_url' => 'sometimes|nullable|string']);
        $changes = $request->only([
            'grade_id',
            'subject_id',
            'topic',
            'sub_topic',
            'title',
            'part_number',
            'description',
            'vimeo_url',
            'answer_vimeo_url',
            'duration',
            'is_active',
        ]);
        return DB::transaction(function () use ($lesson, $changes) {
            $lesson = Lesson::whereKey($lesson->id)->lockForUpdate()->firstOrFail();
            $vimeoUrl = array_key_exists('vimeo_url', $changes) ? $changes['vimeo_url'] : $lesson->vimeo_url;
            $this->ensureLessonMaterial($vimeoUrl, $lesson->has_lesson_pdf
                || $lesson->has_question_pdf || $lesson->has_question_pdf_2);

            $replacedVideoTypes = collect([
                'lesson' => 'vimeo_url',
                'answer' => 'answer_vimeo_url',
            ])->filter(fn (string $field) => array_key_exists($field, $changes)
                && trim((string) $changes[$field]) !== trim((string) $lesson->{$field}));
            $lesson->update($changes);

            if ($replacedVideoTypes->isNotEmpty() && Schema::hasTable('lesson_progress')) {
                LessonProgress::where('lesson_id', $lesson->id)
                    ->whereIn('video_type', $replacedVideoTypes->keys())
                    ->update([
                        'video_source' => null,
                        'position_seconds' => 0,
                        'duration_seconds' => null,
                        'video_started_at' => null,
                        'completed_at' => null,
                    ]);
            }
            return $lesson;
        });
    }

    public function renameTopic(Request $request)
    {
        $this->ensureTutor($request);
        $validated = $request->validate([
            'lesson_ids' => 'required|array|min:1',
            'lesson_ids.*' => 'integer|exists:lessons,id',
            'old_topic' => 'required|string',
            'new_topic' => 'required|string|max:255',
        ]);

        $updated = Lesson::whereIn('id', $validated['lesson_ids'])
            ->where('topic', $validated['old_topic'])
            ->update(['topic' => $validated['new_topic']]);

        return response()->json([
            'message' => 'Topic renamed',
            'updated' => $updated,
        ]);
    }

    public function moveTopic(Request $request)
    {
        $this->ensureTutor($request);
        $validated = $request->validate([
            'lesson_ids' => 'required|array|min:1',
            'lesson_ids.*' => 'integer|exists:lessons,id',
            'grade_id' => 'required|integer|exists:grades,id',
            'subject_id' => 'required|integer|exists:subjects,id',
        ]);

        $updated = Lesson::whereIn('id', $validated['lesson_ids'])
            ->update([
                'grade_id' => $validated['grade_id'],
                'subject_id' => $validated['subject_id'],
            ]);

        return response()->json([
            'message' => 'Topic moved',
            'updated' => $updated,
        ]);
    }

    public function copyTopic(Request $request)
    {
        $this->ensureTutor($request);
        $validated = $request->validate([
            'lesson_ids' => 'required|array|min:1',
            'lesson_ids.*' => 'integer|exists:lessons,id',
            'grade_id' => 'required|integer|exists:grades,id',
            'subject_id' => 'required|integer|exists:subjects,id',
            'new_topic' => 'nullable|string|max:255',
        ]);

        $topic = isset($validated['new_topic']) ? trim($validated['new_topic']) : null;

        $lessons = Lesson::whereIn('id', $validated['lesson_ids'])
            ->orderBy('part_number')
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($lessons, $validated, $topic) {
            foreach ($lessons as $lesson) {
                $this->copyLesson($lesson, $validated['grade_id'], $validated['subject_id'], $topic ?: $lesson->topic);
            }
        });

        return response()->json([
            'message' => 'Topic copied',
            'copied' => $lessons->count(),
        ], 201);
    }

    public function copyGradeTopics(Request $request)
    {
        $this->ensureTutor($request);
        $data = $request->validate([
            'source_grade_id' => 'required|integer|exists:grades,id',
            'subject_id' => 'required|integer|exists:subjects,id',
            'grade_id' => 'required|integer|exists:grades,id|different:source_grade_id',
        ]);

        $result = DB::transaction(function () use ($data) {
            $gradeId = (int) $data['grade_id'];
            $subjectId = (int) $data['subject_id'];
            Grade::query()->lockForUpdate()->findOrFail($gradeId);
            $topicKey = fn (Lesson $lesson) => Str::lower(trim($lesson->topic ?? ''));
            $destination = Lesson::where('grade_id', $gradeId)->where('subject_id', $subjectId)
                ->get(['topic'])->keyBy($topicKey);
            $topics = Lesson::where('grade_id', $data['source_grade_id'])->where('subject_id', $subjectId)
                ->whereRaw("TRIM(topic) <> ''")
                ->orderBy('part_number')->orderBy('id')->get()->groupBy($topicKey);

            $copied = 0;
            $skipped = 0;
            foreach ($topics as $key => $lessons) {
                if ($destination->has($key)) {
                    $skipped++;
                    continue;
                }
                foreach ($lessons as $lesson) {
                    $this->copyLesson($lesson, $gradeId, $subjectId, $lesson->topic);
                }
                $copied++;
            }

            return ['copied' => $copied, 'skipped' => $skipped];
        });

        return response()->json($result, 201);
    }

    private function copyLesson(Lesson $lesson, int $gradeId, int $subjectId, ?string $topic): void
    {
        $copy = $lesson->replicate(['lesson_pdf_path', 'question_pdf_path', 'question_pdf_2_path', 'answer_pdf_path']);
        $copy->grade_id = $gradeId;
        $copy->subject_id = $subjectId;
        $copy->topic = $topic;
        $copy->save();
    }

    public function deleteTopic(Request $request)
    {
        $this->ensureTutor($request);
        $validated = $request->validate([
            'lesson_ids' => 'required|array|min:1',
            'lesson_ids.*' => 'integer|exists:lessons,id',
        ]);

        $deleted = Lesson::whereIn('id', $validated['lesson_ids'])->delete();

        return response()->json([
            'message' => 'Topic deleted',
            'deleted' => $deleted,
        ]);
    }

    // DELETE
    public function destroy(Request $request, Lesson $lesson)
    {
        $this->ensureTutor($request);
        Storage::disk('local')->delete(array_filter([
            $lesson->lesson_pdf_path,
            $lesson->question_pdf_path,
            $lesson->question_pdf_2_path,
            $lesson->answer_pdf_path,
        ]));
        $lesson->delete();

        return response()->json(['message' => 'Deleted']);
    }

    public function uploadPdf(Request $request, Lesson $lesson)
    {
        $this->ensureTutor($request);
        $type = $this->pdfType($request->input('type'));
        $request->validate([
            'type' => 'required|in:lesson,question,question2,answer',
            'pdf' => 'required|file|mimes:pdf|max:20480',
        ]);

        $field = $this->pdfField($type);
        $oldPath = $lesson->{$field};
        $path = $request->file('pdf')->storeAs(
            'lesson-pdfs/' . $lesson->id,
            $type . '-' . Str::uuid() . '.pdf',
            'local'
        );

        $lesson->update([$field => $path]);
        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return response()->json([
            'has_lesson_pdf' => $lesson->has_lesson_pdf,
            'has_question_pdf' => $lesson->has_question_pdf,
            'has_question_pdf_2' => $lesson->has_question_pdf_2,
            'has_answer_pdf' => $lesson->has_answer_pdf,
        ]);
    }

    public function viewPdf(Request $request, Lesson $lesson, string $type)
    {
        $type = $this->pdfType($type);
        $this->ensurePdfAccess($request, $lesson);
        $path = $lesson->{$this->pdfField($type)};

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        if (Schema::hasTable('lesson_progress')) {
            LessonProgress::updateOrCreate([
                'user_id' => $request->user()->id,
                'lesson_id' => $lesson->id,
                'video_type' => 'pdf_' . $type,
            ], ['last_viewed_at' => now()]);
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $type . '-lesson-' . $lesson->id . '.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function recordPdfActivity(Request $request, Lesson $lesson, string $type)
    {
        abort_unless(in_array($type, ['question', 'question2'], true), 422);
        abort_unless($lesson->is_active, 404);
        $this->ensurePdfAccess($request, $lesson);
        abort_unless($request->user()->role === 'student', 403);
        $path = $lesson->{$this->pdfField($type)};
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $validated = $request->validate([
            'activity_session_id' => ['required', 'uuid'],
            'activity_active' => ['required', 'boolean'],
        ]);
        $service = app(StudentLearningActivityService::class);
        if (!$service->ready()) return response()->json(['saved' => false, 'available' => false]);

        DB::transaction(function () use ($request, $lesson, $type, $path, $validated, $service) {
            $record = LessonProgress::firstOrCreate([
                'user_id' => $request->user()->id, 'lesson_id' => $lesson->id, 'video_type' => 'pdf_' . $type,
            ]);
            $record = LessonProgress::whereKey($record->id)->lockForUpdate()->firstOrFail();
            $source = hash('sha256', $path);
            $sourceChanged = $record->video_source !== $source;
            $record->video_source = $source;
            $service->recordActivity($record, $validated, $sourceChanged);
            $record->last_viewed_at = now();
            $record->save();
        });

        return response()->json(['saved' => true, 'available' => true]);
    }

    public function removePdf(Request $request, Lesson $lesson, string $type)
    {
        $this->ensureTutor($request);
        $type = $this->pdfType($type);
        $field = $this->pdfField($type);

        [$lesson, $path] = DB::transaction(function () use ($lesson, $field, $type) {
            $lesson = Lesson::whereKey($lesson->id)->lockForUpdate()->firstOrFail();
            $path = $lesson->{$field};
            if ($path) {
                $lesson->{$field} = null;
                if ($type !== 'answer') {
                    $this->ensureLessonMaterial($lesson->vimeo_url, $lesson->has_lesson_pdf
                        || $lesson->has_question_pdf || $lesson->has_question_pdf_2);
                }
                $lesson->save();
            }

            return [$lesson, $path];
        });
        if ($path) {
            Storage::disk('local')->delete($path);
        }

        return response()->json([
            'has_lesson_pdf' => $lesson->has_lesson_pdf,
            'has_question_pdf' => $lesson->has_question_pdf,
            'has_question_pdf_2' => $lesson->has_question_pdf_2,
            'has_answer_pdf' => $lesson->has_answer_pdf,
        ]);
    }

    private function pdfType(?string $type): string
    {
        abort_unless(in_array($type, ['lesson', 'question', 'question2', 'answer'], true), 404);

        return $type;
    }

    private function ensureLessonMaterial(?string $vimeoUrl, bool $hasPdf): void
    {
        if (trim((string) $vimeoUrl) === '' && !$hasPdf) {
            throw ValidationException::withMessages([
                'material' => 'Add a Vimeo video, Notes PDF or question PDF before saving.',
            ]);
        }
    }

    private function pdfField(string $type): string
    {
        return match ($type) {
            'lesson' => 'lesson_pdf_path',
            'question' => 'question_pdf_path',
            'question2' => 'question_pdf_2_path',
            'answer' => 'answer_pdf_path',
        };
    }

    private function ensureTutor(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }

    private function ensurePdfAccess(Request $request, Lesson $lesson): void
    {
        if (in_array($request->user()->role, ['tutor', 'admin'], true)) {
            return;
        }

        abort_unless(app(ClassroomTopicAccess::class)->allowsLesson($request->user()->id, $lesson), 403);
    }
    /**
     * Get all lessons for a specific grade and subject
     */
    public function get(Request $request, ClassroomTopicAccess $classroom)
    {
        $user = $request->user();
        $data = $request->validate(['grade_id' => 'required|integer', 'subject_id' => 'required|integer']);
        $scope = LessonAccess::where($data + ['user_id' => $user->id]);
        $active = (clone $scope)->active()->latest('updated_at')->latest('id')->get();
        $store = $active->firstWhere('source', LessonAccess::STORE);
        $inClass = $active->firstWhere('source', LessonAccess::CLASSROOM);
        $access = $store ?? $inClass ?? $scope->latest('updated_at')->latest('id')->first();
        $staff = in_array($user->role, ['tutor', 'admin'], true);

        $lessons = Lesson::where($data)->where('is_active', true)->orderBy('id')->get();

        if (!$store && $inClass) {
            $topics = $classroom->visibleTopics($data['grade_id'], $data['subject_id']);
            $lessons = $lessons->filter(fn (Lesson $lesson) => in_array($classroom->topicName($lesson->topic), $topics, true))->values();
        } elseif (!$staff && !$store) {
            foreach ($lessons as $lesson) {
                $lesson->vimeo_url = null;
                $lesson->answer_vimeo_url = null;
            }
        }

        $hasAccess = $active->isNotEmpty();
        if ($hasAccess && Schema::hasTable('lesson_progress')) {
            $progress = LessonProgress::where('user_id', $user->id)
                ->whereIn('lesson_id', $lessons->modelKeys())->get()->groupBy('lesson_id');
            $service = app(LessonProgressService::class);
            foreach ($lessons as $lesson) {
                $lesson->setAttribute('progress', $service->summary($lesson, $progress->get($lesson->id, collect())));
            }
        }

        $links = ($hasAccess || $staff)
            ? app(\App\Services\AutomaticAssessmentService::class)->lessonPaperLinks($user, $data['grade_id'], $data['subject_id'])
            : [];
        $links = array_intersect_key($links, array_flip($lessons->pluck('topic')->filter()->all()));
        $practiceLinks = [];
        if ($hasAccess || $staff) {
            $pools = $lessons->pluck('topic')->filter()->unique()->map(fn ($topic) =>
                \App\Services\TopicPractice::pool($data['grade_id'], $data['subject_id'], $topic))->values()->all();
            try {
                $practiceLinks = app(\App\Services\TopicPractice::class)->availableTopics($user, $pools);
            } catch (\Throwable $exception) {
                report($exception);
                $practiceLinks = null;
            }
        }
        return response()->json([
            'lessons' => $lessons,
            'paper_links' => (object) $links,
            'practice_links' => $practiceLinks,
            'access' => [
                'has_access' => $hasAccess,
                'status' => $access->status ?? null,
                'expires_at' => $access->expires_at ?? null,
            ]
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function myCourses(Request $request)
    {
        $courses = LessonAccess::with(['subject', 'grade'])
            ->latestActiveForUser(auth()->id())
            ->select('lesson_access.*')
            ->get();

        if (!$request->boolean('grouped')) {
            return $courses;
        }
        if ($courses->isEmpty()) {
            return ['courses' => [], 'groups' => []];
        }

        $courseKey = fn ($course) => $course->grade_id.':'.$course->subject_id;
        $active = $courses->toBase()->keyBy($courseKey);
        $groups = [];
        $groupedKeys = [];
        $packages = PackageAccessRequest::with('package:id,name,group_in_my_courses,my_courses_group_name')
            ->where('user_id', $request->user()->id)
            ->where('status', 'accepted')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('updated_at')->latest('id')->get();

        foreach ($packages as $purchase) {
            $expiry = $purchase->expires_at ?? $purchase->updated_at->copy()->addMonths((int) $purchase->duration_months);
            $showGroup = $purchase->package?->group_in_my_courses ?? $purchase->group_in_my_courses;
            if (!$showGroup || !$expiry->isFuture()) {
                continue;
            }

            $id = $purchase->package_id ? 'package-'.$purchase->package_id : 'purchase-'.$purchase->id;
            $keys = collect($purchase->subjects)->map(fn ($subject) => $subject['grade_id'].':'.$subject['subject_id'])
                ->intersect($active->keys())->all();
            if ($keys === []) {
                continue;
            }

            $members = $active->only($keys);
            if (isset($groups[$id])) {
                $members = $groups[$id]['courses']->keyBy($courseKey)->union($members);
            }
            $groupedKeys += array_fill_keys($keys, true);
            $groups[$id] ??= [
                'id' => $id,
                'name' => $purchase->package
                    ? ($purchase->package->my_courses_group_name ?: $purchase->package->name)
                    : ($purchase->my_courses_group_name ?: $purchase->package_name),
                'grade_name' => $purchase->grade_name,
            ];
            $groups[$id]['courses'] = $members->values();
        }

        return ['courses' => $active->except(array_keys($groupedKeys))->values(), 'groups' => array_values($groups)];
    }
}
