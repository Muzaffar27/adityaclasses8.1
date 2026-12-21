<?php

namespace App\Console;

use App\Services\StudentLearningActivityService;
use App\Services\WeeklyLearningReportService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // An interrupted run must not leave the scheduler locked for a full day.
        if (config('services.assessments.scheduler_enabled', false)) {
            $schedule->command('assessments:reconcile --limit=20')->everyMinute()->withoutOverlapping(10);
        }
        $schedule->command('assessments:audit-approved --save')->weeklyOn(1, '03:00')->withoutOverlapping(30);
        $schedule->command('assessments:approve-verified-answers --apply --limit=20')->everyFiveMinutes()->withoutOverlapping(10);
        if (config('answer_ai.automatic')) {
            $schedule->command('assessments:generate-answer-drafts --limit=5')->everyFiveMinutes()->withoutOverlapping(4);
        }
        if (config('services.whatsapp.weekly_enabled')) {
            $schedule->command('whatsapp:weekly-reports --send')
                ->weeklyOn(6, WeeklyLearningReportService::SEND_TIME)
                ->timezone(StudentLearningActivityService::TIMEZONE)
                ->withoutOverlapping(120);
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
