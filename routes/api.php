<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\LessonAccessController;
use App\Http\Controllers\ClassroomAccessController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PackageAccessController;
use App\Http\Controllers\HomeImageController;
use App\Http\Controllers\HomepageContentController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Controllers\LessonProgressController;
use App\Http\Middleware\RequireConfirmedName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

//Auth
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me',      [AuthController::class, 'me']);
    Route::patch('/account/name', [AuthController::class, 'updateName']);
    Route::put('/updateUserInfo', [UserController::class, 'updateUserInfo']);
    Route::put('/updateUserPwd', [UserController::class, 'updateUserPwd']);
});
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

Route::post('/client-error', function (Request $request) {
    if ($request->input('type') === 'local-playback-diagnostic') {
        abort_unless(app()->environment('local') && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true), 404);
        $input = $request->validate([
            'run_id' => 'required|uuid', 'tab_id' => 'required|uuid', 'lesson_id' => 'required|integer|min:1',
            'video_type' => 'required|in:lesson,answer', 'events' => 'required|array|max:20',
            'events.*.stage' => 'required|string|max:60', 'events.*.at' => 'required|date',
            'events.*.httpStatus' => 'sometimes|integer|between:0,599',
            'events.*.seconds' => 'sometimes|numeric', 'events.*.duration' => 'sometimes|numeric',
            'events.*.completed' => 'sometimes|boolean', 'events.*.playbackSeen' => 'sometimes|boolean',
            'events.*.readySeen' => 'sometimes|boolean', 'events.*.online' => 'sometimes|boolean',
            'events.*.controlled' => 'sometimes|boolean', 'events.*.method' => 'sometimes|string|max:250',
            'events.*.name' => 'sometimes|string|max:250', 'events.*.message' => 'sometimes|string|max:250',
            'events.*.value' => 'sometimes', 'events.*.visibility' => 'sometimes|string|max:30',
            'events.*.navigationType' => 'sometimes|string|max:30',
        ]);
        $keys = array_flip(['stage', 'at', 'httpStatus', 'seconds', 'duration', 'completed', 'playbackSeen', 'readySeen', 'method', 'name', 'message', 'value', 'visibility', 'online', 'controlled', 'navigationType']);
        $input['events'] = array_map(function ($event) use ($keys) {
            $event = array_intersect_key($event, $keys);
            foreach ($event as $key => $value) {
                $event[$key] = is_string($value) ? substr(preg_replace('~https?://\S+~', '[url]', $value), 0, 250)
                    : ((is_numeric($value) || is_bool($value)) ? $value : null);
            }
            return $event;
        }, $input['events']);
        Log::build(['driver' => 'single', 'path' => storage_path('logs/playback-debug.log')])->info('local-playback', $input);
        return response()->json(['logged' => true]);
    }
    $payload = $request->all();
    $cacheNames = array_slice(array_map(
        fn ($name) => substr((string) $name, 0, 120),
        is_array($payload['cacheNames'] ?? null) ? $payload['cacheNames'] : []
    ), 0, 12);
    $context = [
        'type' => substr((string) ($payload['type'] ?? 'unknown'), 0, 120),
        'message' => substr((string) ($payload['message'] ?? ''), 0, 1000),
        'stack' => substr((string) ($payload['stack'] ?? ''), 0, 4000),
        'url' => substr((string) ($payload['url'] ?? ''), 0, 500),
        'source' => substr((string) ($payload['source'] ?? ''), 0, 500),
        'user_agent' => substr((string) ($payload['userAgent'] ?? $request->userAgent() ?? ''), 0, 500),
        'display_mode' => substr((string) ($payload['displayMode'] ?? ''), 0, 80),
        'service_worker' => $payload['serviceWorker'] ?? null,
        'build_asset' => substr((string) ($payload['buildAsset'] ?? ''), 0, 500),
        'asset_origin_mismatch' => (bool) ($payload['assetOriginMismatch'] ?? false),
        'ip' => $request->ip(),
    ];

    if ($context['type'] === 'pdf-viewer-error') {
        $workerState = is_array($payload['serviceWorkerState'] ?? null)
            ? array_intersect_key($payload['serviceWorkerState'], array_flip(['active', 'waiting', 'installing']))
            : [];
        $context['pdf_diagnostics'] = [
            'stage' => substr((string) ($payload['pdfStage'] ?? ''), 0, 80),
            'page' => is_numeric($payload['pdfPage'] ?? null) ? (int) $payload['pdfPage'] : null,
            'pages' => is_numeric($payload['pdfPages'] ?? null) ? (int) $payload['pdfPages'] : null,
            'pdf_path' => substr((string) ($payload['pdfPath'] ?? ''), 0, 500),
            'worker_path' => substr((string) ($payload['workerPath'] ?? ''), 0, 500),
            'online' => filter_var($payload['online'] ?? null, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            'viewport' => [
                'width' => is_numeric($payload['viewportWidth'] ?? null) ? (int) $payload['viewportWidth'] : null,
                'height' => is_numeric($payload['viewportHeight'] ?? null) ? (int) $payload['viewportHeight'] : null,
                'pixel_ratio' => is_numeric($payload['devicePixelRatio'] ?? null) ? (float) $payload['devicePixelRatio'] : null,
            ],
            'device_memory' => is_numeric($payload['deviceMemory'] ?? null) ? (float) $payload['deviceMemory'] : null,
            'hardware_concurrency' => is_numeric($payload['hardwareConcurrency'] ?? null) ? (int) $payload['hardwareConcurrency'] : null,
            'cache_names' => $cacheNames,
            'service_worker_state' => array_map(
                fn ($state) => substr((string) $state, 0, 40),
                $workerState
            ),
        ];
    }

    Log::warning('Frontend client error', $context);

    file_put_contents(
        storage_path('logs/client-errors.log'),
        now()->toDateTimeString() . ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );

    if (
        ($context['type'] === 'pdf-viewer-error') ||
        in_array($context['display_mode'], ['standalone', 'ios-standalone'], true)
    ) {
        $pwaContext = $context;
        unset($pwaContext['ip']);
        file_put_contents(
            storage_path('logs/pwa-errors.log'),
            now()->toDateTimeString() . ' ' . json_encode($pwaContext, JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }

    return response()->noContent();
});

//User routes
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/admin/students/{student}/automatic-test-papers', [\App\Http\Controllers\AutomaticAssessmentController::class, 'enrol'])->whereNumber('student');
    Route::get('/admin/automatic-test-papers', [\App\Http\Controllers\AutomaticAssessmentController::class, 'index']);
    Route::put('/admin/automatic-test-papers/{enrolment}', [\App\Http\Controllers\AutomaticAssessmentController::class, 'update'])->whereNumber('enrolment');
    Route::post('/admin/automatic-test-papers/batches/{batch}/cancel', [\App\Http\Controllers\AutomaticAssessmentController::class, 'cancel'])->whereUuid('batch');
    Route::post('/admin/automatic-test-papers/{enrolment}/reconcile', [\App\Http\Controllers\AutomaticAssessmentController::class, 'reconcile'])->whereNumber('enrolment')->middleware('throttle:10,1,automatic-test-paper-reconcile:');
    Route::get('/admin/question-answer-keys', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'index']);
    Route::get('/admin/question-answer-keys/questions/{question}', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'show'])->where('question', '[a-f0-9]{64}');
    Route::post('/admin/question-answer-keys/questions/{question}/generate', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'generate'])->where('question', '[a-f0-9]{64}')->middleware('throttle:20,1,answer-key-generate:');
    Route::post('/admin/question-answer-keys/questions/{question}', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'store'])->where('question', '[a-f0-9]{64}');
    Route::post('/admin/question-answer-keys/{key}/approve', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'approve'])->whereUuid('key');
    Route::post('/admin/question-answer-keys/{key}/revoke', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'revoke'])->whereUuid('key');
    Route::get('/test-papers', [\App\Http\Controllers\TestPaperController::class, 'index']);
    Route::get('/test-papers/attention', [\App\Http\Controllers\TestPaperController::class, 'attention']);
    Route::get('/test-papers/topic-status', [\App\Http\Controllers\AutomaticAssessmentController::class, 'topicStatus']);
    Route::get('/admin/test-papers', [\App\Http\Controllers\TestPaperController::class, 'adminIndex']);
    Route::get('/admin/test-papers/timing', [\App\Http\Controllers\TestPaperController::class, 'timing']);
    Route::post('/admin/test-papers', [\App\Http\Controllers\TestPaperController::class, 'store'])->middleware('throttle:10,1,saved-test-paper-create:');
    Route::get('/test-papers/{paper}', [\App\Http\Controllers\TestPaperController::class, 'show'])->whereUuid('paper');
    Route::post('/test-papers/{paper}/start', [\App\Http\Controllers\TestPaperController::class, 'start'])->whereUuid('paper');
    Route::put('/test-papers/{paper}/answers', [\App\Http\Controllers\TestPaperController::class, 'saveAnswers'])->whereUuid('paper');
    Route::post('/test-papers/{paper}/submit', [\App\Http\Controllers\TestPaperController::class, 'submit'])->whereUuid('paper');
    Route::post('/admin/test-papers/{paper}/cancel', [\App\Http\Controllers\TestPaperController::class, 'cancel'])->whereUuid('paper');
    Route::post('/admin/test-papers/{paper}/replace', [\App\Http\Controllers\TestPaperController::class, 'replace'])->whereUuid('paper')->middleware('throttle:10,1,saved-test-paper-replace:');
    Route::get('/test-papers/{paper}/diagrams/{hash}', [\App\Http\Controllers\TestPaperController::class, 'diagram'])->whereUuid('paper')->where('hash', '[a-f0-9]{64}');
    Route::get('/admin/registrations/export', [\App\Http\Controllers\RegistrationManagementController::class, 'export']);
    Route::post('/admin/registrations/deletion-preview', [\App\Http\Controllers\RegistrationManagementController::class, 'previewDeletion'])->middleware('throttle:20,1,registration-delete-preview:');
    Route::post('/admin/registrations/deletion-review', [\App\Http\Controllers\RegistrationManagementController::class, 'deletionReview']);
    Route::delete('/admin/registrations', [\App\Http\Controllers\RegistrationManagementController::class, 'deleteRegistrations'])->middleware('throttle:10,1,registration-delete:');
    Route::get('/admin/registrations', [\App\Http\Controllers\RegistrationManagementController::class, 'index']);
    Route::get('/admin/registrations/{id}', [\App\Http\Controllers\RegistrationManagementController::class, 'show'])->whereNumber('id');
    Route::put('/admin/registrations/{id}', [\App\Http\Controllers\RegistrationManagementController::class, 'update'])->whereNumber('id');
    Route::post('/admin/registrations/{id}/resend-acknowledgement', [\App\Http\Controllers\RegistrationManagementController::class, 'resendAcknowledgement'])
        ->whereNumber('id')->middleware('throttle:6,1,registration-mail:');
    Route::get('/getStudents', [UserController::class, 'getStudents']);
    Route::put('/students/{student}/profile', [UserController::class, 'updateStudentProfile']);
    Route::post('/students/{student}/reset-password', [UserController::class, 'resetPassword']);
    Route::get('/students/{student}/learning-activity', [UserController::class, 'learningActivity']);
    Route::post('/whatsapp/test', [WhatsAppController::class, 'sendTest']);
    Route::get('/whatsapp/weekly-preview/{student}', [WhatsAppController::class, 'weeklyPreview'])->whereNumber('student');
    Route::get('/student/dashboard', [StudentDashboardController::class, 'show']);
    Route::get('/admin/test-paper-students', [StudentDashboardController::class, 'assessmentStudents']);
    Route::get('/admin/test-paper-students/{student}/performance', [StudentDashboardController::class, 'assessmentPerformance'])->whereNumber('student');
    Route::get('/lesson-progress/{lesson}', [LessonProgressController::class, 'show']);
    Route::put('/lesson-progress/{lesson}/completion', [LessonProgressController::class, 'complete']);
    Route::put('/lesson-progress/{lesson}', [LessonProgressController::class, 'update']);
});

Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::get('/lessons/all', [LessonController::class, 'all']);
    Route::post('/admin/lessons/rename-topic', [LessonController::class, 'renameTopic']);
    Route::post('/admin/lessons/move-topic', [LessonController::class, 'moveTopic']);
    Route::post('/admin/lessons/copy-topic', [LessonController::class, 'copyTopic']);
    Route::post('/admin/lessons/copy-grade-topics', [LessonController::class, 'copyGradeTopics']);
    Route::post('/admin/lessons/delete-topic', [LessonController::class, 'deleteTopic']);
    Route::post('/admin/lessons/{lesson}/pdf', [LessonController::class, 'uploadPdf']);
    Route::get('/admin/lessons/{lesson}/question-bank', [\App\Http\Controllers\LessonQuestionBankController::class, 'show']);
    Route::get('/admin/generation-report/lessons', [\App\Http\Controllers\TopicPracticeController::class, 'lessons']);
    Route::match(['get','post'], '/admin/generation-report/{pool}', [\App\Http\Controllers\TopicPracticeController::class, 'review'])->where('pool', '[a-f0-9]{64}');
    Route::get('/test-papers/practice/topics', [\App\Http\Controllers\TopicPracticeController::class, 'topics']);
    Route::post('/test-papers/practice/{pool}/start', [\App\Http\Controllers\TopicPracticeController::class, 'start'])->where('pool', '[a-f0-9]{64}');
    Route::put('/test-papers/practice/{id}', [\App\Http\Controllers\TopicPracticeController::class, 'save'])->whereUuid('id');
    Route::get('/admin/generation-report', \App\Http\Controllers\GenerationReportController::class);
    Route::get('/admin/question-reviews', [\App\Http\Controllers\QuestionReviewController::class, 'index']);
    Route::get('/admin/question-reviews/counts', [\App\Http\Controllers\QuestionReviewController::class, 'counts']);
    Route::get('/admin/question-corrections', [\App\Http\Controllers\QuestionCorrectionController::class, 'index']);
    Route::post('/admin/question-reviews/{id}/flag', [\App\Http\Controllers\QuestionCorrectionController::class, 'flag']);
    Route::put('/admin/question-corrections/{id}', [\App\Http\Controllers\QuestionCorrectionController::class, 'correct']);
    Route::post('/admin/question-corrections/lesson-sources/{source}', [\App\Http\Controllers\QuestionCorrectionController::class, 'createFromLessonSource'])->whereNumber('source');
    Route::get('/admin/question-reviews/pdfs', [\App\Http\Controllers\QuestionReviewController::class, 'pdfs']);
    Route::get('/admin/question-reviews/pdfs/{source}', [\App\Http\Controllers\QuestionReviewController::class, 'pdf'])->whereNumber('source');
    Route::post('/admin/question-reviews/pdfs/{source}/approve', [\App\Http\Controllers\QuestionReviewController::class, 'approvePdf'])->whereNumber('source');
    Route::post('/admin/question-reviews/issues/{id}/retry', [\App\Http\Controllers\QuestionReviewController::class, 'retryIssue']);
    Route::post('/admin/question-reviews/issues/{id}/draft', [\App\Http\Controllers\QuestionReviewController::class, 'draftIssue']);
    Route::get('/admin/question-reviews/{id}/diagrams/{index}', [\App\Http\Controllers\QuestionReviewController::class, 'diagram']);
    Route::put('/admin/question-reviews/{id}', [\App\Http\Controllers\QuestionReviewController::class, 'decide']);
    Route::delete('/admin/lessons/{lesson}/pdf/{type}', [LessonController::class, 'removePdf']);
    Route::get('/lessons/{lesson}/pdf/{type}', [LessonController::class, 'viewPdf']);
    Route::put('/lessons/{lesson}/pdf/{type}/activity', [LessonController::class, 'recordPdfActivity']);
    Route::apiResource('admin/lessons', LessonController::class);
});

//Grade routes
Route::get('/grades', [GradeController::class, 'get']);
Route::post('/addGrade', [GradeController::class, 'add']);

//Subject routes
Route::get('/subjects', [SubjectController::class, 'get']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/addSubject', [SubjectController::class, 'add']);
    Route::put('/subjects/{subject}', [SubjectController::class, 'update']);
    Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy']);
});

//Lesson routes
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->get('/lessons', [LessonController::class, 'get']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->get('/myCourses', [LessonController::class, 'myCourses']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->delete('/myCourses/{grade}/{subject}', [LessonAccessController::class, 'leaveCourse'])
    ->whereNumber('grade')->whereNumber('subject');

//LessonAccess routes
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/lesson-access/request', [LessonAccessController::class, 'request']);
    Route::post('/lesson-access/accept', [LessonAccessController::class, 'accept']);
    Route::post('/lesson-access/refuse', [LessonAccessController::class, 'refuse']);
    Route::patch('/lesson-access/{access}/source', [LessonAccessController::class, 'move'])->whereNumber('access');
    Route::delete('/lesson-access/{id}', [LessonAccessController::class, 'destroy']);
    Route::get('/lesson-access/list_request', [LessonAccessController::class, 'listRequests']);
    Route::get('/lesson-access/store-history', [\App\Http\Controllers\StoreAccessHistoryController::class, 'index']);
    Route::get('/classroom-access/catalog', [ClassroomAccessController::class, 'catalog']);
    Route::post('/classroom-access/request', [ClassroomAccessController::class, 'store']);
    Route::get('/classroom-access/courses', [ClassroomAccessController::class, 'courses']);
    Route::get('/classroom-access/courses/{grade}/{subject}/topics', [ClassroomAccessController::class, 'topics'])
        ->whereNumber(['grade', 'subject']);
    Route::post('/classroom-access/courses/{grade}/{subject}/topics', [ClassroomAccessController::class, 'release'])
        ->whereNumber(['grade', 'subject']);
    Route::put('/classroom-access/courses/{grade}/{subject}/topics', [ClassroomAccessController::class, 'updateVisibility'])
        ->whereNumber(['grade', 'subject']);
    Route::post('/lesson-access/accept-multiple', [LessonAccessController::class, 'acceptMultiple']);
    Route::post('/lesson-access/refuse-multiple', [LessonAccessController::class, 'refuseMultiple']);
    // Route::get('/lesson-access/count', [LessonAccessController::class, 'count']);
});

Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/package-access/request', [PackageAccessController::class, 'store']);
    Route::get('/package-access/requests', [PackageAccessController::class, 'index']);
    Route::put('/package-access/requests/{packageRequest}', [PackageAccessController::class, 'decide']);
    Route::patch('/package-access/requests/{packageRequest}/source', [PackageAccessController::class, 'move'])->whereNumber('packageRequest');
});

//Package routes
Route::get('/packages', [PackageController::class, 'index']);
Route::post('/packages/store', [PackageController::class, 'store']);
Route::put('/packages/update/{id}', [PackageController::class, 'update']);
Route::delete('/packages/delete/{id}', [PackageController::class, 'destroy']);
Route::get('/packages/admin', [PackageController::class, 'adminIndex']);

//Homepage image routes
Route::get('/homepage-images', [HomeImageController::class, 'index']);
Route::post('/homepage-images', [HomeImageController::class, 'store']);
Route::put('/homepage-images/{filename}', [HomeImageController::class, 'update']);
Route::delete('/homepage-images/{filename}', [HomeImageController::class, 'destroy']);


Route::get('/announcement', [AnnouncementController::class, 'show']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::get('/admin/announcement', [AnnouncementController::class, 'edit']);
    Route::post('/announcement/save', [AnnouncementController::class, 'save']);
});

// Homepage content
Route::get('/homepage-content', [HomepageContentController::class, 'show']);
Route::post('/homepage-content/save', [HomepageContentController::class, 'save']);
