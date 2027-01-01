<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\TutorGroupController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\LessonAccessController;
use App\Http\Controllers\ClassroomAccessController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PackageAccessController;
use App\Http\Controllers\HomeImageController;
use App\Http\Controllers\HomeFactController;
use App\Http\Controllers\HomeFactBackgroundController;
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
Route::get('/student-grades', [GradeController::class, 'classes']);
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
    Route::get('/admin/account-roles', [\App\Http\Controllers\AdminAccessController::class, 'index']);
    Route::put('/admin/account-roles/{account}', [\App\Http\Controllers\AdminAccessController::class, 'update'])->whereNumber('account');
    Route::get('/admin/tutor-groups', [TutorGroupController::class, 'index'])->middleware('tool:liveClass');
    Route::post('/admin/tutor-groups', [TutorGroupController::class, 'save'])->middleware('tool:liveClass');
    Route::put('/admin/tutor-groups/{group}', [TutorGroupController::class, 'save'])->whereNumber('group')->middleware('tool:liveClass');
    Route::delete('/admin/tutor-groups/{group}', [TutorGroupController::class, 'destroy'])->whereNumber('group')->middleware('tool:liveClass');
    Route::get('/admin/tutor-groups/{group}/progress', [TutorGroupController::class, 'progress'])->whereNumber('group')->middleware('tool:liveClass');
    Route::post('/test-papers/presence', [TutorGroupController::class, 'presence']);
    Route::post('/test-papers/socket', \App\Http\Controllers\ClassroomSocketController::class)
        ->middleware('throttle:15,1,classroom-socket:');
    Route::get('/test-papers/classroom/history', [\App\Http\Controllers\ClassroomHelpController::class, 'history']);
    Route::match(['get', 'post'], '/test-papers/classroom/{type}/{attempt}/{number}', [\App\Http\Controllers\ClassroomHelpController::class, 'question'])
        ->whereIn('type', ['paper', 'practice'])->whereUuid('attempt')->whereNumber('number');
    Route::post('/admin/students/{student}/automatic-test-papers', [\App\Http\Controllers\AutomaticAssessmentController::class, 'enrol'])->whereNumber('student')->middleware('tool:testPapers');
    Route::get('/admin/automatic-test-papers', [\App\Http\Controllers\AutomaticAssessmentController::class, 'index'])->middleware('tool:testPapers');
    Route::put('/admin/automatic-test-papers/{enrolment}', [\App\Http\Controllers\AutomaticAssessmentController::class, 'update'])->whereNumber('enrolment')->middleware('tool:testPapers');
    Route::post('/admin/automatic-test-papers/batches/{batch}/cancel', [\App\Http\Controllers\AutomaticAssessmentController::class, 'cancel'])->whereUuid('batch')->middleware('tool:testPapers');
    Route::post('/admin/automatic-test-papers/{enrolment}/reconcile', [\App\Http\Controllers\AutomaticAssessmentController::class, 'reconcile'])->whereNumber('enrolment')->middleware('throttle:10,1,automatic-test-paper-reconcile:')->middleware('tool:testPapers');
    Route::get('/admin/question-answer-keys', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'index'])->middleware('tool:answerReview');
    Route::get('/admin/question-answer-keys/questions/{question}', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'show'])->where('question', '[a-f0-9]{64}')->middleware('tool:answerReview');
    Route::post('/admin/question-answer-keys/questions/{question}/generate', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'generate'])->where('question', '[a-f0-9]{64}')->middleware('throttle:20,1,answer-key-generate:')->middleware('tool:answerReview');
    Route::post('/admin/question-answer-keys/questions/{question}', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'store'])->where('question', '[a-f0-9]{64}')->middleware('tool:answerReview');
    Route::post('/admin/question-answer-keys/{key}/approve', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'approve'])->whereUuid('key')->middleware('tool:answerReview');
    Route::post('/admin/question-answer-keys/{key}/revoke', [\App\Http\Controllers\QuestionAnswerKeyController::class, 'revoke'])->whereUuid('key')->middleware('tool:answerReview');
    Route::get('/test-papers', [\App\Http\Controllers\TestPaperController::class, 'index']);
    Route::get('/test-papers/attention', [\App\Http\Controllers\TestPaperController::class, 'attention']);
    Route::get('/test-papers/topic-status', [\App\Http\Controllers\AutomaticAssessmentController::class, 'topicStatus']);
    Route::get('/admin/test-papers', [\App\Http\Controllers\TestPaperController::class, 'adminIndex'])->middleware('tool:testPapers');
    Route::get('/admin/test-papers/timing', [\App\Http\Controllers\TestPaperController::class, 'timing'])->middleware('tool:testPapers');
    Route::post('/admin/test-papers', [\App\Http\Controllers\TestPaperController::class, 'store'])->middleware('throttle:10,1,saved-test-paper-create:')->middleware('tool:testPapers');
    Route::get('/test-papers/{paper}', [\App\Http\Controllers\TestPaperController::class, 'show'])->whereUuid('paper');
    Route::post('/test-papers/{paper}/start', [\App\Http\Controllers\TestPaperController::class, 'start'])->whereUuid('paper');
    Route::put('/test-papers/{paper}/answers', [\App\Http\Controllers\TestPaperController::class, 'saveAnswers'])->whereUuid('paper');
    Route::post('/test-papers/{paper}/submit', [\App\Http\Controllers\TestPaperController::class, 'submit'])->whereUuid('paper');
    Route::post('/admin/test-papers/{paper}/cancel', [\App\Http\Controllers\TestPaperController::class, 'cancel'])->whereUuid('paper')->middleware('tool:testPapers');
    Route::post('/admin/test-papers/{paper}/replace', [\App\Http\Controllers\TestPaperController::class, 'replace'])->whereUuid('paper')->middleware('throttle:10,1,saved-test-paper-replace:')->middleware('tool:testPapers');
    Route::get('/test-papers/{paper}/diagrams/{hash}', [\App\Http\Controllers\TestPaperController::class, 'diagram'])->whereUuid('paper')->where('hash', '[a-f0-9]{64}');
    Route::get('/admin/registrations/capacities', [\App\Http\Controllers\RegistrationManagementController::class, 'capacityOverview'])->middleware('tool:registrations');
    Route::put('/admin/registrations/capacities', [\App\Http\Controllers\RegistrationManagementController::class, 'saveCapacity'])->middleware('tool:registrations');
    Route::get('/admin/registrations/export', [\App\Http\Controllers\RegistrationManagementController::class, 'export'])->middleware('tool:registrations');
    Route::post('/admin/registrations/deletion-preview', [\App\Http\Controllers\RegistrationManagementController::class, 'previewDeletion'])->middleware('throttle:20,1,registration-delete-preview:')->middleware('tool:registrations');
    Route::post('/admin/registrations/deletion-review', [\App\Http\Controllers\RegistrationManagementController::class, 'deletionReview'])->middleware('tool:registrations');
    Route::delete('/admin/registrations', [\App\Http\Controllers\RegistrationManagementController::class, 'deleteRegistrations'])->middleware('throttle:10,1,registration-delete:')->middleware('tool:registrations');
    Route::get('/admin/registrations', [\App\Http\Controllers\RegistrationManagementController::class, 'index'])->middleware('tool:registrations');
    Route::get('/admin/registrations/{id}', [\App\Http\Controllers\RegistrationManagementController::class, 'show'])->whereNumber('id')->middleware('tool:registrations');
    Route::put('/admin/registrations/{id}', [\App\Http\Controllers\RegistrationManagementController::class, 'update'])->whereNumber('id')->middleware('tool:registrations');
    Route::post('/admin/registrations/{id}/resend-acknowledgement', [\App\Http\Controllers\RegistrationManagementController::class, 'resendAcknowledgement'])->middleware('tool:registrations')
        ->whereNumber('id')->middleware('throttle:6,1,registration-mail:');
    Route::get('/getStudents', [UserController::class, 'getStudents'])->middleware('tool:students');
    Route::put('/students/{student}/profile', [UserController::class, 'updateStudentProfile'])->middleware('tool:students');
    Route::post('/students/{student}/reset-password', [UserController::class, 'resetPassword'])->middleware('tool:students');
    Route::get('/students/{student}/learning-activity', [UserController::class, 'learningActivity'])->middleware('tool:students');
    Route::post('/whatsapp/test', [WhatsAppController::class, 'sendTest'])->middleware('tool:whatsapp');
    Route::get('/whatsapp/weekly-preview/{student}', [WhatsAppController::class, 'weeklyPreview'])->whereNumber('student')->middleware('tool:whatsapp');
    Route::get('/student/dashboard', [StudentDashboardController::class, 'show']);
    Route::get('/admin/test-paper-students', [StudentDashboardController::class, 'assessmentStudents'])->middleware('tool:testPapers');
    Route::get('/admin/test-paper-students/{student}/performance', [StudentDashboardController::class, 'assessmentPerformance'])->whereNumber('student')->middleware('tool:testPapers');
    Route::get('/lesson-progress/{lesson}', [LessonProgressController::class, 'show']);
    Route::put('/lesson-progress/{lesson}/completion', [LessonProgressController::class, 'complete']);
    Route::put('/lesson-progress/{lesson}', [LessonProgressController::class, 'update']);
});

Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::get('/lessons/all', [LessonController::class, 'all'])->middleware('tool:lessons');
    Route::post('/admin/lessons/rename-topic', [LessonController::class, 'renameTopic'])->middleware('tool:lessons');
    Route::post('/admin/lessons/move-topic', [LessonController::class, 'moveTopic'])->middleware('tool:lessons');
    Route::post('/admin/lessons/copy-topic', [LessonController::class, 'copyTopic'])->middleware('tool:lessons');
    Route::post('/admin/lessons/copy-grade-topics', [LessonController::class, 'copyGradeTopics'])->middleware('tool:lessons');
    Route::post('/admin/lessons/delete-topic', [LessonController::class, 'deleteTopic'])->middleware('tool:lessons');
    Route::post('/admin/lessons/{lesson}/pdf', [LessonController::class, 'uploadPdf'])->middleware('tool:lessons');
    Route::get('/admin/lessons/{lesson}/question-bank', [\App\Http\Controllers\LessonQuestionBankController::class, 'show'])->middleware('tool:lessons,questionReview');
    Route::get('/admin/generation-report/lessons', [\App\Http\Controllers\TopicPracticeController::class, 'lessons'])->middleware('tool:generation,questionReview,answerReview');
    Route::match(['get','post'], '/admin/generation-report/{pool}', [\App\Http\Controllers\TopicPracticeController::class, 'review'])->where('pool', '[a-f0-9]{64}')->middleware('tool:generation');
    Route::get('/test-papers/practice/topics', [\App\Http\Controllers\TopicPracticeController::class, 'topics']);
    Route::post('/test-papers/practice/{pool}/start', [\App\Http\Controllers\TopicPracticeController::class, 'start'])->where('pool', '[a-f0-9]{64}');
    Route::get('/test-papers/practice/{id}', [\App\Http\Controllers\TopicPracticeController::class, 'show'])->whereUuid('id');
    Route::put('/test-papers/practice/{id}', [\App\Http\Controllers\TopicPracticeController::class, 'save'])->whereUuid('id');
    Route::get('/admin/generation-report', \App\Http\Controllers\GenerationReportController::class)->middleware('tool:generation');
    Route::get('/admin/question-reviews', [\App\Http\Controllers\QuestionReviewController::class, 'index'])->middleware('tool:questionReview,answerReview');
    Route::get('/admin/question-reviews/counts', [\App\Http\Controllers\QuestionReviewController::class, 'counts'])->middleware('tool:questionReview,answerReview');
    Route::get('/admin/question-corrections', [\App\Http\Controllers\QuestionCorrectionController::class, 'index'])->middleware('tool:questionReview,answerReview');
    Route::post('/admin/question-reviews/{id}/flag', [\App\Http\Controllers\QuestionCorrectionController::class, 'flag'])->middleware('tool:questionReview');
    Route::put('/admin/question-corrections/{id}', [\App\Http\Controllers\QuestionCorrectionController::class, 'correct'])->middleware('tool:questionReview');
    Route::post('/admin/question-corrections/lesson-sources/{source}', [\App\Http\Controllers\QuestionCorrectionController::class, 'createFromLessonSource'])->whereNumber('source')->middleware('tool:questionReview');
    Route::get('/admin/question-reviews/pdfs', [\App\Http\Controllers\QuestionReviewController::class, 'pdfs'])->middleware('tool:questionReview,answerReview');
    Route::get('/admin/question-reviews/pdfs/{source}', [\App\Http\Controllers\QuestionReviewController::class, 'pdf'])->whereNumber('source')->middleware('tool:questionReview,answerReview');
    Route::post('/admin/question-reviews/pdfs/{source}/approve', [\App\Http\Controllers\QuestionReviewController::class, 'approvePdf'])->whereNumber('source')->middleware('tool:questionReview');
    Route::post('/admin/question-reviews/issues/{id}/retry', [\App\Http\Controllers\QuestionReviewController::class, 'retryIssue'])->middleware('tool:questionReview');
    Route::post('/admin/question-reviews/issues/{id}/draft', [\App\Http\Controllers\QuestionReviewController::class, 'draftIssue'])->middleware('tool:questionReview');
    Route::post('/admin/question-reviews/issues/{id}/resolve', [\App\Http\Controllers\QuestionReviewController::class, 'resolveIssue'])->middleware('tool:questionReview');
    Route::get('/admin/question-reviews/{id}/diagrams/{index}', [\App\Http\Controllers\QuestionReviewController::class, 'diagram'])->middleware('tool:questionReview,answerReview');
    Route::put('/admin/question-reviews/{id}', [\App\Http\Controllers\QuestionReviewController::class, 'decide'])->middleware('tool:questionReview');
    Route::delete('/admin/lessons/{lesson}/pdf/{type}', [LessonController::class, 'removePdf'])->middleware('tool:lessons');
    Route::get('/lessons/{lesson}/pdf/{type}', [LessonController::class, 'viewPdf']);
    Route::put('/lessons/{lesson}/pdf/{type}/activity', [LessonController::class, 'recordPdfActivity']);
    Route::apiResource('admin/lessons', LessonController::class)->middleware('tool:lessons');
});

//Grade routes
Route::get('/grades', [GradeController::class, 'get']);
Route::post('/addGrade', [GradeController::class, 'add'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:lessons']);

//Subject routes
Route::get('/subjects', [SubjectController::class, 'get']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/addSubject', [SubjectController::class, 'add'])->middleware('tool:lessons');
    Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->middleware('tool:lessons');
    Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->middleware('tool:lessons');
});

//Lesson routes
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->get('/lessons', [LessonController::class, 'get']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->get('/myCourses', [LessonController::class, 'myCourses']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->delete('/myCourses/{grade}/{subject}', [LessonAccessController::class, 'leaveCourse'])
    ->whereNumber('grade')->whereNumber('subject');

//LessonAccess routes
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/lesson-access/request', [LessonAccessController::class, 'request']);
    Route::post('/lesson-access/accept', [LessonAccessController::class, 'accept'])->middleware('tool:students,access');
    Route::post('/lesson-access/refuse', [LessonAccessController::class, 'refuse'])->middleware('tool:access');
    Route::patch('/lesson-access/{access}/source', [LessonAccessController::class, 'move'])->whereNumber('access')->middleware('tool:students,access');
    Route::delete('/lesson-access/{id}', [LessonAccessController::class, 'destroy'])->middleware('tool:students,access');
    Route::get('/lesson-access/list_request', [LessonAccessController::class, 'listRequests'])->middleware('tool:access');
    Route::get('/lesson-access/store-history', [\App\Http\Controllers\StoreAccessHistoryController::class, 'index'])->middleware('tool:access');
    Route::get('/classroom-access/catalog', [ClassroomAccessController::class, 'catalog']);
    Route::post('/classroom-access/request', [ClassroomAccessController::class, 'store']);
    Route::get('/classroom-access/courses', [ClassroomAccessController::class, 'courses'])->middleware('tool:access');
    Route::get('/classroom-access/courses/{grade}/{subject}/topics', [ClassroomAccessController::class, 'topics'])->middleware('tool:access')
        ->whereNumber(['grade', 'subject']);
    Route::post('/classroom-access/courses/{grade}/{subject}/topics', [ClassroomAccessController::class, 'release'])->middleware('tool:access')
        ->whereNumber(['grade', 'subject']);
    Route::put('/classroom-access/courses/{grade}/{subject}/topics', [ClassroomAccessController::class, 'updateVisibility'])->middleware('tool:access')
        ->whereNumber(['grade', 'subject']);
    Route::post('/lesson-access/accept-multiple', [LessonAccessController::class, 'acceptMultiple'])->middleware('tool:access');
    Route::post('/lesson-access/refuse-multiple', [LessonAccessController::class, 'refuseMultiple'])->middleware('tool:access');
    // Route::get('/lesson-access/count', [LessonAccessController::class, 'count']);
});

Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::post('/package-access/request', [PackageAccessController::class, 'store']);
    Route::get('/package-access/requests', [PackageAccessController::class, 'index'])->middleware('tool:access');
    Route::put('/package-access/requests/{packageRequest}', [PackageAccessController::class, 'decide'])->middleware('tool:access');
    Route::patch('/package-access/requests/{packageRequest}/source', [PackageAccessController::class, 'move'])->whereNumber('packageRequest')->middleware('tool:students,access');
});

//Package routes
Route::get('/packages', [PackageController::class, 'index']);
Route::post('/packages/store', [PackageController::class, 'store'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:packageList']);
Route::put('/packages/update/{id}', [PackageController::class, 'update'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:packageList']);
Route::delete('/packages/delete/{id}', [PackageController::class, 'destroy'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:packageList']);
Route::get('/packages/admin', [PackageController::class, 'adminIndex'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:packageList']);

//Homepage image routes
Route::get('/homepage-images', [HomeImageController::class, 'index']);
Route::post('/homepage-images', [HomeImageController::class, 'store'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::put('/homepage-images/{filename}', [HomeImageController::class, 'update'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::delete('/homepage-images/{filename}', [HomeImageController::class, 'destroy'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::get('/homepage-facts', [HomeFactController::class, 'published']);
Route::get('/homepage-facts/current', [HomeFactController::class, 'current']);
Route::get('/homepage-facts/manage', [HomeFactController::class, 'manage'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::put('/homepage-facts/review', [HomeFactController::class, 'review'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::get('/homepage-fact-backgrounds', [HomeFactBackgroundController::class, 'published']);
Route::get('/homepage-fact-backgrounds/manage', [HomeFactBackgroundController::class, 'manage'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::post('/homepage-fact-backgrounds', [HomeFactBackgroundController::class, 'store'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);
Route::put('/homepage-fact-backgrounds/review', [HomeFactBackgroundController::class, 'review'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:homeImages']);

Route::get('/announcement', [AnnouncementController::class, 'show']);
Route::middleware(['auth:sanctum', RequireConfirmedName::class])->group(function () {
    Route::get('/admin/announcement', [AnnouncementController::class, 'edit'])->middleware('tool:announcement');
    Route::post('/announcement/save', [AnnouncementController::class, 'save'])->middleware('tool:announcement');
});

// Homepage content
Route::get('/homepage-content', [HomepageContentController::class, 'show']);
Route::post('/homepage-content/save', [HomepageContentController::class, 'save'])->middleware(['auth:sanctum', RequireConfirmedName::class, 'tool:footerContent,demoVideos']);
