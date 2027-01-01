<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/


Route::domain('www.adityaclasses.mu')->get('/{any?}', function () {
    return redirect()->to('https://adityaclasses.mu/' . ltrim(request()->path(), '/'), 301);
})->where('any', '.*');

Route::get('/admin/clear-cache', function () {
    abort_unless(PHP_SAPI === 'cli' && defined('ADITYA_RELEASE_CONSOLE'), 404);
    Artisan::call('config:clear');
    Artisan::call('route:clear');
    Artisan::call('cache:clear');
    return response()->json(['done' => true]);
});

Route::get('/admin/migrate', function () {
    abort_unless(PHP_SAPI === 'cli' && defined('ADITYA_RELEASE_CONSOLE'), 404);
    try {
        // This is the same as running "php artisan migrate" in terminal
        Artisan::call('migrate', ['--force' => true]);

        // Show exactly what happened (e.g., "Migrated: create_lessons_table")
        return "<pre>" . Artisan::output() . "</pre>";
    } catch (\Exception $e) {
        return "Migration Error: " . $e->getMessage();
    }
});

Route::get('/admin/check-db', function () {
    abort_unless(PHP_SAPI === 'cli' && defined('ADITYA_RELEASE_CONSOLE'), 404);
    $tables = DB::select('SHOW TABLES');
    return response()->json($tables);
});

// Route::get('/admin/import-final', function () {
//     $path = storage_path('app/fixed_final_migration.csv');

//     if (!File::exists($path)) return "CSV not found!";

//     $file = fopen($path, "r");
//     fgetcsv($file); // Skip Header

//     $count = 0;

//     while (($row = fgetcsv($file)) !== FALSE) {
//         // Make sure there are enough columns
//         if (count($row) < 5) continue;

//         // Map columns
//         $subjectName = $row[0]; // Mathematics
//         $gradeName   = $row[1]; // Grade 9
//         $topic       = $row[2]; // Trigonometry
//         $title       = $row[3]; // Trigonometry part 3
//         $vimeoUrl    = $row[4]; // Vimeo link

//         // Create or get subject/grade
//         $subject = Subject::firstOrCreate(['name' => $subjectName]);
//         $grade   = Grade::firstOrCreate(['name' => $gradeName]);

//         // Extract part number from title
//         $partNumber = null;
//         if (preg_match('/part\s+(\d+)/i', $title, $matches)) {
//             $partNumber = (int)$matches[1];
//         }

//         // Create lesson
//         Lesson::updateOrCreate([
//             'subject_id'  => $subject->id,
//             'grade_id'    => $grade->id,
//             'topic'       => $topic,
//             'title'       => $title,
//             'vimeo_url'   => $vimeoUrl,
//             'part_number' => $partNumber,
//             'is_active'   => true,
//         ]);

//         $count++;
//     }

//     fclose($file);

//     return "Successfully imported $count lessons!";
// });

// Standalone course registration; no student login is created.
Route::view('/registration', 'registration')
    ->name('registration');
Route::post('/registration/availability', [\App\Http\Controllers\CourseRegistrationController::class, 'availability'])
    ->middleware('throttle:60,1');
Route::post('/registration', [\App\Http\Controllers\CourseRegistrationController::class, 'store'])
    ->middleware('throttle:6,1')->name('registration.store');

Route::get('/{any}', function () {
    $initialGrades = null;
    if (in_array(request()->path(), ['/', 'home', 'login', 'register'], true)) {
        try {
            $initialGrades = app(\App\Http\Controllers\GradeController::class)->availableGrades();
        } catch (\Throwable $error) {
            report($error);
        }
    }

    return response()
        ->view('welcome', ['initialGrades' => $initialGrades])
        ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
        ->header('Pragma', 'no-cache')
        ->header('Expires', '0');
})->where('any', '.*');
