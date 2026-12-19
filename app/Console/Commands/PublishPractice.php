<?php

namespace App\Console\Commands;

use App\Models\Lesson;
use App\Services\TopicPractice;
use App\Services\TopicWorkOrder;
use Illuminate\Console\Command;

class PublishPractice extends Command
{
    protected $signature = 'assessments:publish-practice {--apply : Publish validated practice questions} {--topic= : Restrict publishing to this topic number}';
    protected $description = 'Preview or fill topic practice pools using approved answer keys and independently calculated questions';

    public function handle(TopicPractice $practice): int
    {
        $pending = collect($practice->lessonCounts())->where('pending', '>', 0);
        $topics = Lesson::whereIn('id', $pending->keys())->pluck('topic', 'id');
        if ($this->option('topic') !== null) {
            $number = filter_var($this->option('topic'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($number === false) {
                $this->error('Topic must be a positive integer.');
                return self::FAILURE;
            }
            $pending = $pending->filter(fn ($counts, $lessonId) => TopicWorkOrder::number($topics->get($lessonId)) === $number);
        }
        $pools = $pending->sortBy(fn ($counts, $lessonId) => TopicWorkOrder::number($topics->get($lessonId)))
            ->pluck('pool')->unique();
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
