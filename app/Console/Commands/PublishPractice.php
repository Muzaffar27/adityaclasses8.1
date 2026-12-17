<?php

namespace App\Console\Commands;

use App\Services\TopicPractice;
use Illuminate\Console\Command;

class PublishPractice extends Command
{
    protected $signature = 'assessments:publish-practice {--apply : Publish validated variations for existing approved keys}';
    protected $description = 'Preview or fill topic practice pools using current tutor-approved questions and answers';

    public function handle(TopicPractice $practice): int
    {
        $pools = collect($practice->lessonCounts())->where('pending', '>', 0)->pluck('pool')->unique();
        $count = 0;
        foreach ($pools as $pool) {
            $count += $this->option('apply')
                ? $practice->publishPool($pool)
                : collect($practice->drafts($pool))->where('status', 'pending')->count();
        }
        $this->info(($this->option('apply') ? 'Published ' : 'Preview only. Eligible variations: ').$count);
        return self::SUCCESS;
    }
}
