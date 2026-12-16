<?php

namespace App\Services;

use App\Models\LessonAccess;
use App\Models\LessonProgress;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WeeklyLearningReportService
{
    public const SEND_TIME = '20:00';

    public function cutoff(): CarbonImmutable
    {
        $now = CarbonImmutable::now(StudentLearningActivityService::TIMEZONE);
        $saturday = $now->startOfWeek(CarbonInterface::SATURDAY)->setTimeFromTimeString(self::SEND_TIME);

        return $now->lt($saturday) ? $saturday->subWeek() : $saturday;
    }

    public function preview(User $student, ?CarbonImmutable $end = null): array
    {
        $end ??= $this->cutoff();
        $start = $end->subWeek();
        $from = $start->timezone(config('app.timezone'));
        $until = $end->timezone(config('app.timezone'));

        $subjects = LessonAccess::latestActiveForUser($student->id)->with('subject:id,name')->get()
            ->mapWithKeys(fn (LessonAccess $access) => [$access->subject_id => $access->subject->name]);

        $attemptQuery = $this->reportableAttempts($end)
            ->where('batches.student_id', $student->id)
            ->orderBy('attempts.submitted_at')->orderBy('attempts.id')
            ->select(['papers.id as paper_id', 'batches.subject_id', 'papers.subject_name', 'papers.grade_name',
                'papers.status', 'attempts.marked_at', 'attempts.score', 'attempts.total_marks', 'batches.topics']);
        if (Schema::hasColumn('test_paper_attempts', 'marking_results')) {
            $attemptQuery->addSelect('attempts.marking_results');
        }
        $attempts = $attemptQuery->get();
        $markedPaperIds = $attempts->filter(fn ($attempt) => filled($attempt->marking_results ?? null))->pluck('paper_id');
        $questionsByPaper = DB::table('test_paper_questions')->whereIn('paper_id', $markedPaperIds)
            ->get(['paper_id', 'position', 'topic'])->groupBy('paper_id');

        $completions = LessonProgress::with('lesson.subject')->where('user_id', $student->id)
            ->whereIn('video_type', ['lesson', 'answer'])
            ->where('completed_at', '>=', $from)->where('completed_at', '<', $until)->get()
            ->filter(fn (LessonProgress $row) => $row->lesson && app(LessonProgressService::class)->matchesCurrentSource($row));

        $names = $subjects->union($attempts->pluck('subject_name', 'subject_id'))
            ->union($completions->pluck('lesson.subject.name', 'lesson.subject_id'))->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $testsBySubject = $attempts->groupBy('subject_id');
        $completionsBySubject = $completions->groupBy('lesson.subject_id');
        $activity = app(StudentLearningActivityService::class)->summary($student->id, $start->toDateString(), $end->subDay()->toDateString());
        $profile = $student->studentProfile;
        $firstName = trim((string) $student->first_name);
        $lastName = trim((string) $student->last_name);
        $name = $firstName !== '' && $lastName !== '' ? "$firstName $lastName" : $student->name;

        return [
            'student' => ['id' => $student->id, 'name' => $this->plainText((string) $name)],
            'period' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'start_at' => $start->toIso8601String(),
                'end_at' => $end->toIso8601String(),
                'timezone' => StudentLearningActivityService::TIMEZONE,
            ],
            'guardian' => [
                'has_whatsapp_number' => filled($profile?->guardian_phone),
                'report_consent' => $profile?->guardian_report_consent_at !== null,
            ],
            'activity' => collect($activity)->only(['available', 'active_days', 'playback_seconds', 'question_pdf_seconds'])->all(),
            'subjects' => $names->map(function ($name, $id) use ($testsBySubject, $completionsBySubject, $questionsByPaper, $until) {
                $videos = $completionsBySubject->get($id, collect());
                $tests = $testsBySubject->get($id, collect())->map(function ($attempt) use ($questionsByPaper, $until) {
                    $marked = $attempt->status === 'marked' && $attempt->score !== null && $attempt->total_marks > 0
                        && $attempt->marked_at !== null && CarbonImmutable::parse($attempt->marked_at)->lt($until);

                    return [
                        'grade' => $attempt->grade_name,
                        'topics' => json_decode($attempt->topics, true),
                        'topic_results' => $marked ? TopicPaperResults::counts(
                            $questionsByPaper->get($attempt->paper_id, []),
                            json_decode($attempt->marking_results ?? '[]', true) ?? [],
                        ) : [],
                        'status' => $marked ? 'marked' : 'awaiting_review',
                        'score' => $marked ? (float) $attempt->score : null,
                        'total_marks' => $marked ? (float) $attempt->total_marks : null,
                    ];
                });

                return [
                    'name' => $name,
                    'completed_lessons' => $videos->where('video_type', 'lesson')->count(),
                    'completed_answer_videos' => $videos->where('video_type', 'answer')->count(),
                    'tests' => $tests->all(),
                ];
            })->values()->all(),
        ];
    }

    public function reportableAttempts(CarbonImmutable $end): Builder
    {
        $start = $end->subWeek()->timezone(config('app.timezone'));
        $until = $end->timezone(config('app.timezone'));

        return DB::table('assessment_batches as batches')
            ->join('test_papers as papers', 'papers.batch_id', '=', 'batches.id')
            ->join('test_paper_attempts as attempts', 'attempts.paper_id', '=', 'papers.id')
            ->whereIn('papers.status', ['submitted', 'awaiting_review', 'marked'])
            ->where(function (Builder $query) use ($start, $until) {
                $query->where('attempts.submitted_at', '>=', $start)->where('attempts.submitted_at', '<', $until)
                    ->orWhere(fn (Builder $marked) => $marked->where('papers.status', 'marked')
                        ->where('attempts.marked_at', '>=', $start)->where('attempts.marked_at', '<', $until));
            });
    }

    private function gradeBlocks(array $report, bool $whatsAppFormatting = false): array
    {
        $blocks = [];
        foreach ($report['subjects'] as $subject) {
            $subjectName = $this->plainText($subject['name']);
            $testsByGrade = collect($subject['tests'])->groupBy(fn ($test) => $this->plainText($test['grade']) ?: 'Grade unavailable');
            foreach ($testsByGrade as $grade => $tests) {
                $topics = [];
                foreach ($tests as $test) {
                    $names = array_unique([...($test['topics'] ?? []), ...array_keys($test['topic_results'])]);
                    foreach ($names as $topic) {
                        $result = $test['topic_results'][$topic] ?? null;
                        $label = preg_replace('/^\d+[.)]\s+/u', '', $this->plainText($topic));
                        if ($result) {
                            $letter = TopicPaperResults::grade($result['correct'], $result['total']);
                            $topics[$label][] = $whatsAppFormatting ? "*$letter*" : $letter;
                        } else {
                            $topics[$label][] = $test['status'] === 'marked' ? 'Topic grade unavailable' : 'Awaiting marking';
                        }
                    }
                }

                $marked = $tests->where('status', 'marked');
                $score = round($marked->sum('score'), 2);
                $maximum = round($marked->sum('total_marks'), 2);
                $subjectGrade = 'Awaiting marking';
                if ($maximum > 0) {
                    $letter = TopicPaperResults::grade($score, $maximum);
                    $subjectGrade = $whatsAppFormatting ? "*$letter*" : $letter;
                }
                $blocks[$grade][] = ['subject' => $subjectName, 'grade' => $subjectGrade, 'topics' => $topics];
            }
        }

        uksort($blocks, 'strnatcasecmp');
        return $blocks;
    }

    public function resultLines(array $report): array
    {
        $lines = [];
        foreach ($this->gradeBlocks($report) as $grade => $subjects) {
            $groups = array_map(fn ($subject) => implode('; ', [
                "{$subject['subject']} · {$subject['grade']}",
                ...$this->topicLines($subject['topics']),
            ]), $subjects);
            $lines[] = $grade.' · '.implode(' | ', $groups);
        }
        return $lines;
    }

    public function whatsAppMessage(array $report): string
    {
        $week = $this->periodLabel($report);
        $sections = [
            "*{$report['student']['name']}*\nAditya Classes",
            "*Weekly Assessment Report*\n_{$week}_",
        ];
        foreach ($this->gradeBlocks($report, whatsAppFormatting: true) as $grade => $subjects) {
            $groups = array_map(fn ($subject) => implode("\n", [
                "{$subject['subject']} · {$subject['grade']}",
                ...$this->topicLines($subject['topics'], indented: true),
            ]), $subjects);
            $sections[] = count($groups) === 1
                ? "*$grade* · ".$groups[0]
                : "*$grade*\n".implode("\n\n", $groups);
        }
        return implode("\n\n", $sections);
    }

    private function topicLines(array $topics, bool $indented = false): array
    {
        // A word joiner preserves the leading spaces on topic rows.
        $prefix = $indented ? "\u{2060}\u{2002}\u{2002}" : '';
        return array_map(
            fn ($topic, $results) => $prefix.implode(' / ', $results).' · '.$topic,
            array_keys($topics),
            array_values($topics),
        );
    }

    private function plainText(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(['*', '_', '~', '`'], '', $text)));
    }

    public function periodLabel(array $report): string
    {
        $start = CarbonImmutable::parse($report['period']['start_at']);
        $end = CarbonImmutable::parse($report['period']['end_at']);

        if ($start->format('Y-m') === $end->format('Y-m')) {
            return $start->format('j').'–'.$end->format('j F Y');
        }

        $startFormat = $start->year === $end->year ? 'j F' : 'j F Y';
        return $start->format($startFormat).' – '.$end->format('j F Y');
    }
}
