<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HomeFactBackgroundController extends Controller
{
    private const THEMES = [
        'space', 'ocean', 'animals', 'insects', 'plants', 'body', 'senses', 'weather',
        'earth', 'food', 'inventions', 'technology', 'geography', 'history', 'transport', 'art',
        'music', 'language', 'materials', 'time', 'environment', 'mauritius', 'culture', 'sports',
        'general', 'number', 'algebra', 'geometry', 'probability', 'statistics', 'accounts', 'mechanics',
    ];

    private const ORIGINAL_THEMES = [
        'accounting.jpg' => 'accounts',
        'chance.jpg' => 'probability',
        'discount.jpg' => 'number',
        'fractions.jpg' => 'number',
        'geometry.jpg' => 'geometry',
        'library.jpg' => 'general',
        'notebook.jpg' => 'algebra',
        'profit.jpg' => 'accounts',
        'triangle.jpg' => 'geometry',
    ];

    private function directory(): string
    {
        return public_path('images/home-facts');
    }

    private function metadataPath(): string
    {
        return storage_path('app/homepage_fact_backgrounds.json');
    }

    private function metadata(): array
    {
        $path = $this->metadataPath();
        return json_decode(File::get(File::exists($path) ? $path : resource_path('homepage/homepage_fact_backgrounds.json')), true) ?? [];
    }

    private function backgrounds(): array
    {
        if (!File::isDirectory($this->directory())) return [];

        $metadata = $this->metadata();
        $backgrounds = [];

        foreach (File::files($this->directory()) as $file) {
            if (!in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'])) continue;

            $name = $file->getFilename();
            $prefix = Str::before($name, '-');
            $theme = self::ORIGINAL_THEMES[$name] ?? (in_array($prefix, self::THEMES) ? $prefix : 'general');
            $review = $metadata[$name] ?? [];
            preg_match('/-pexels-(\d+)\./', $name, $source);
            $backgrounds[$name] = [
                'name' => $name,
                'url' => '/images/home-facts/' . rawurlencode($name),
                'size' => $file->getSize(),
                'theme' => $review['theme'] ?? $theme,
                'status' => $review['status'] ?? 'active',
                'source' => isset($source[1]) ? 'https://www.pexels.com/photo/' . $source[1] . '/' : null,
            ];
        }

        ksort($backgrounds);
        return $backgrounds;
    }

    public function published()
    {
        return response()->json(collect($this->backgrounds())->where('status', 'active')->map(fn ($background) => [
            'name' => $background['name'],
            'url' => $background['url'],
            'theme' => $background['theme'],
        ])->values());
    }

    public function manage()
    {
        return response()->json(array_values($this->backgrounds()));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192',
            'theme' => ['required', Rule::in(self::THEMES)],
        ]);

        File::ensureDirectoryExists($this->directory());
        $file = $request->file('image');
        $slug = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 60, '');
        $name = $data['theme'] . '-' . $slug . '-' . Str::random(8) . '.' . $file->extension();
        $file->move($this->directory(), $name);

        return response()->json($this->backgrounds()[$name], 201);
    }

    public function review(Request $request)
    {
        $backgrounds = $this->backgrounds();
        $data = $request->validate([
            'names' => 'required|array|min:1|max:100',
            'names.*' => ['required', 'string', 'distinct', Rule::in(array_keys($backgrounds))],
            'status' => 'required_without:theme|in:active,hidden,deleted',
            'theme' => ['required_without:status', Rule::in(self::THEMES)],
        ]);

        $updated = Cache::lock('homepage-fact-backgrounds', 10)->block(5, function () use ($data, $backgrounds) {
            $metadata = $this->metadata();
            $updated = [];
            foreach ($data['names'] as $name) {
                $review = $metadata[$name] ?? [];
                if (isset($data['status'])) $review['status'] = $data['status'];
                if (isset($data['theme'])) $review['theme'] = $data['theme'];
                $metadata[$name] = $review;
                $updated[] = array_merge($backgrounds[$name], $review);
            }

            File::replace($this->metadataPath(), json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return $updated;
        });

        return response()->json($updated);
    }
}
