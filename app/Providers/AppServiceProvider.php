<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app['config']->set('question_bank.max_source_attempts', 3);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Models\Lesson::observe(\App\Observers\LessonQuestionBankObserver::class);
        \App\Models\LessonProgress::observe(\App\Observers\AssessmentProgressObserver::class);
    }
}
