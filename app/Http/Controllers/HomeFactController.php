<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\HomepageFactRotation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HomeFactController extends Controller
{
    private const SOURCES = [
        'math' => 'https://openstax.org/details/books/prealgebra-2e',
        'algebra' => 'https://openstax.org/details/books/algebra-and-trigonometry-2e',
        'calculus' => 'https://openstax.org/details/books/calculus-volume-1',
        'stats' => 'https://openstax.org/details/books/introductory-statistics-2e',
        'accounts' => 'https://openstax.org/details/books/principles-financial-accounting',
        'physics' => 'https://openstax.org/details/books/physics',
    ];

    private function catalog(): array
    {
        $facts = [];
        $group = [];
        $position = 0;

        foreach (File::lines(resource_path('homepage/homepage_fact_catalog.txt')) as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (str_starts_with($line, '@')) {
                $group = explode('|', substr($line, 1));
                $position = 0;
                continue;
            }

            [$key, $subject, $topic, $level, $image, $source] = $group;
            $independentBackgrounds = str_starts_with($source, 'https://');
            [$heading, $detail, $factReference] = array_pad(explode('|', $line, $independentBackgrounds ? 3 : 2), 3, null);
            $id = $key . '-' . str_pad((string) ++$position, 2, '0', STR_PAD_LEFT);
            $facts[$id] = [
                'id' => $id,
                'subject' => $subject,
                'topic' => $topic,
                'level' => $level,
                'theme' => $independentBackgrounds ? $image : $this->theme($key, $subject, $image),
                'url' => $independentBackgrounds ? null : '/images/home-facts/' . $image . '.jpg',
                'reference' => $factReference ?? ($independentBackgrounds ? $source : self::SOURCES[$source]),
                'fact_text' => $heading . "\n" . $detail,
            ];
        }

        return $facts;
    }

    private function theme(string $key, string $subject, string $image): string
    {
        return match (true) {
            $subject === 'Accounts' => 'accounts',
            $subject === 'Mechanics' => 'mechanics',
            in_array($key, ['stats-basics', 'statistics-data', 'sampling']) => 'statistics',
            in_array($key, ['probability', 'binomial', 'conditional', 'random-var', 'distributions']) => 'probability',
            in_array($key, ['number', 'fractions', 'percent', 'ratio']) => 'number',
            in_array($image, ['geometry', 'triangle']) && $key !== 'linear' => 'geometry',
            default => 'algebra',
        };
    }

    private function reviewPath(): string
    {
        return storage_path('app/homepage_fact_reviews.json');
    }

    private function reviews(): array
    {
        $path = $this->reviewPath();
        return File::exists($path) ? (json_decode(File::get($path), true) ?? []) : [];
    }

    private function reviewedFacts(): array
    {
        $reviews = $this->reviews();
        return array_values(array_map(function ($fact) use ($reviews) {
            $review = $reviews[$fact['id']] ?? [];
            return array_merge($fact, $review, ['status' => $review['status'] ?? 'approved']);
        }, $this->catalog()));
    }

    public function published()
    {
        $groups = collect($this->reviewedFacts())->where('status', 'approved')
            ->groupBy('theme')->map(fn ($group) => $group->values());
        $rounds = $groups->map(fn ($group) => $group->count())->max() ?? 0;
        $rotation = [];

        // Interleave categories so successive days explore different subjects.
        for ($index = 0; $index < $rounds; $index++) {
            foreach ($groups as $group) {
                if (!$group->has($index)) continue;
                $fact = $group[$index];
                $rotation[] = [
                    'id' => $fact['id'],
                    'url' => $fact['url'],
                    'theme' => $fact['theme'],
                    'fact_text' => $fact['fact_text'],
                ];
            }
        }

        return response()->json($rotation);
    }

    public function current(HomepageFactRotation $rotation)
    {
        $facts = collect($this->reviewedFacts())->where('status', 'approved')->keyBy('id')->all();
        $now = now('Indian/Mauritius');
        $slot = intdiv($now->timestamp + 4 * 3600 - 6 * 3600, 86400) * 3
            + ($now->hour < 6 ? 2 : intdiv($now->hour - 6, 6));

        $fact = Cache::lock('homepage-fact-rotation', 10)->block(5, function () use ($rotation, $facts, $slot) {
            $path = storage_path('app/homepage_fact_rotation.json');
            $state = File::exists($path) ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR) : [];
            $updated = $rotation->advance($state, array_keys($facts), $slot);
            if ($updated !== $state) {
                File::replace($path, json_encode($updated, JSON_THROW_ON_ERROR));
            }
            return $facts[$updated['current'] ?? ''] ?? null;
        });

        return response()->json($fact)->header('Cache-Control', 'no-store');
    }

    public function manage()
    {
        return response()->json($this->reviewedFacts());
    }

    public function review(Request $request)
    {
        $catalog = $this->catalog();
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => ['required', 'string', 'distinct', Rule::in(array_keys($catalog))],
            'status' => 'required_without:fact_text|in:pending,approved,hidden,deleted',
            'fact_text' => 'required_without:status|string|max:140',
        ]);

        if (isset($data['fact_text']) && count($data['ids']) !== 1) {
            throw ValidationException::withMessages(['fact_text' => 'Edit one fact at a time.']);
        }

        $updated = Cache::lock('homepage-fact-reviews', 10)->block(5, function () use ($data, $catalog) {
            $reviews = $this->reviews();
            $updated = [];

            foreach ($data['ids'] as $id) {
                $review = $reviews[$id] ?? [];
                if (isset($data['status'])) $review['status'] = $data['status'];
                if (isset($data['fact_text'])) $review['fact_text'] = $data['fact_text'];
                $reviews[$id] = $review;
                $updated[] = array_merge($catalog[$id], $review, ['status' => $review['status'] ?? 'pending']);
            }

            File::replace($this->reviewPath(), json_encode($reviews, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return $updated;
        });

        return response()->json($updated);
    }
}
