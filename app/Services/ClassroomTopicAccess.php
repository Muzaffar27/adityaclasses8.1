<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\LessonAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ClassroomTopicAccess
{
    public function topics(int $grade, int $subject): Collection
    {
        $topics = Lesson::where('grade_id', $grade)->where('subject_id', $subject)
            ->where('is_active', true)->orderBy('id')->pluck('topic');
        $released = DB::table('classroom_topic_releases')->where('grade_id', $grade)
            ->where('subject_id', $subject)->pluck('topic');

        return $this->topicStates($topics, $released);
    }

    public function annotateLessons(Collection $lessons): void
    {
        $courseKey = fn ($row) => $row->grade_id.':'.$row->subject_id;
        $releases = DB::table('classroom_topic_releases')->get()->groupBy($courseKey);
        $states = $lessons->where('is_active', true)->sortBy('id')->groupBy($courseKey)
            ->map(fn (Collection $course, string $key) => $this->topicStates(
                $course->pluck('topic'), $releases->get($key, collect())->pluck('topic')
            )->keyBy('name'));

        $lessons->each(function (Lesson $lesson) use ($states, $courseKey) {
            $lesson->setAttribute('classroom_topic', $states->get($courseKey($lesson))?->get($this->topicName($lesson->topic)));
        });
    }

    public function setVisibility(int $grade, int $subject, string $name, bool $visible): array
    {
        $topic = $this->topics($grade, $subject)->first(fn ($topic) => $topic['name'] === $name);
        abort_unless($topic, 422, 'This topic has no active lessons or is no longer available.');
        abort_if($topic['first'] && !$visible, 422, 'The first topic is always visible to classroom students.');

        if ($topic['visible'] !== $visible) {
            $scope = ['grade_id' => $grade, 'subject_id' => $subject, 'topic' => $name];
            if ($visible) {
                DB::table('classroom_topic_releases')->insertOrIgnore($scope);
            } else {
                DB::table('classroom_topic_releases')->where($scope)->delete();
            }
        }

        return array_replace($topic, ['visible' => $visible]);
    }

    private function topicStates(Collection $names, Collection $released): Collection
    {
        $topics = $names->map(fn ($topic) => $this->topicName($topic))->unique()->sortBy(function (string $topic) {
            return preg_match('/^\d+/', $topic, $number) ? (int) $number[0] : -1;
        })->values();

        return $topics->map(fn ($topic, $index) => [
            'name' => $topic,
            'visible' => $index === 0 || $released->containsStrict($topic),
            'first' => $index === 0,
        ]);
    }

    public function visibleTopics(int $grade, int $subject): array
    {
        return $this->topics($grade, $subject)->where('visible', true)->pluck('name')->all();
    }

    public function topicName(?string $topic): string
    {
        return $topic === null || $topic === '' ? 'General' : $topic;
    }

    public function allowsLesson(int $user, Lesson $lesson): bool
    {
        $sources = LessonAccess::where('user_id', $user)->where('grade_id', $lesson->grade_id)
            ->where('subject_id', $lesson->subject_id)->active()->pluck('source');

        return $sources->contains(LessonAccess::STORE) || ($lesson->is_active && $sources->contains(LessonAccess::CLASSROOM)
            && in_array($this->topicName($lesson->topic), $this->visibleTopics($lesson->grade_id, $lesson->subject_id), true));
    }

    public function courseRestrictions(Collection $accesses): array
    {
        $restricted = [];

        foreach ($accesses->where('source', LessonAccess::CLASSROOM) as $access) {
            $alsoHasStoreAccess = LessonAccess::where('user_id', $access->user_id)->where('grade_id', $access->grade_id)
                ->where('subject_id', $access->subject_id)->where('source', LessonAccess::STORE)->active()->exists();

            if (!$alsoHasStoreAccess) {
                $restricted[$access->grade_id.':'.$access->subject_id] = $this->visibleTopics($access->grade_id, $access->subject_id);
            }
        }

        return $restricted;
    }

    public function limitToCourses(Builder $query, Collection $accesses, array $restricted): void
    {
        $query->where(function ($courses) use ($accesses, $restricted) {
            foreach ($accesses as $access) {
                $courses->orWhere(function ($course) use ($access, $restricted) {
                    $course->where('grade_id', $access->grade_id)->where('subject_id', $access->subject_id);
                    $topics = $restricted[$access->grade_id.':'.$access->subject_id] ?? null;
                    if ($topics !== null) {
                        $course->where(function ($query) use ($topics) {
                            $query->whereIn('topic', $topics);
                            if (in_array('General', $topics, true)) {
                                $query->orWhereNull('topic')->orWhere('topic', '');
                            }
                        });
                    }
                });
            }
        });
    }
}
