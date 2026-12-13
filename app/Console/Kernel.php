<?php

namespace App\Console;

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
        $schedule->command('assessments:reconcile --limit=20')->everyMinute()->withoutOverlapping(10);
        if (config('answer_ai.automatic')) {
            $schedule->command('assessments:generate-answer-drafts --limit=5')->everyFiveMinutes()->withoutOverlapping(4);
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
