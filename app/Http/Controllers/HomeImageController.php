<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class HomeImageController extends Controller
{
    private function directory(): string
    {
        return public_path('images/home');
    }

    private function metadataPath(): string
    {
        return storage_path('app/homepage_images.json');
    }

    private function metadata(): array
    {
        $path = $this->metadataPath();
        if (!File::exists($path)) $path = resource_path('homepage/homepage_images.json');
        return json_decode(File::get($path), true) ?? [];
    }

    private function activeFilenames($files): array
    {
        $data = $this->metadata();

        return $data['active'] ?? [];
    }

    private function dailyFactFilenames(): array
    {
        $data = $this->metadata();
        return $data['daily_facts'] ?? [];
    }

    private function factTexts(): array
    {
        $data = $this->metadata();
        return $data['fact_texts'] ?? [];
    }

    private function saveMetadata(array $active, array $dailyFacts, ?array $factTexts = null): void
    {
        File::put($this->metadataPath(), json_encode([
            'active' => array_values(array_unique($active)),
            'daily_facts' => array_values(array_unique($dailyFacts)),
            'fact_texts' => $factTexts ?? $this->factTexts(),
        ], JSON_PRETTY_PRINT));
    }

    public function index()
    {
        $directory = $this->directory();

        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $files = collect(File::files($directory))
            ->filter(fn($file) => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp']))
            ->sortBy(fn($file) => $file->getFilename())
            ->values();

        $active = $this->activeFilenames($files);
        $dailyFacts = $this->dailyFactFilenames();
        $factTexts = $this->factTexts();

        $images = $files->map(fn($file) => [
                'name' => $file->getFilename(),
                'url' => '/images/home/' . $file->getFilename(),
                'size' => $file->getSize(),
                'updated_at' => date('Y-m-d H:i:s', $file->getMTime()),
                'active' => in_array($file->getFilename(), $active),
                'role' => in_array($file->getFilename(), $dailyFacts) ? 'daily_fact' : 'rotating',
                'fact_text' => $factTexts[$file->getFilename()] ?? '',
            ]);

        return response()->json($images);
    }

    public function store(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192',
            'role' => 'sometimes|in:rotating,daily_fact',
        ]);

        $directory = $this->directory();

        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $file = $request->file('image');
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();
        $filename = Str::slug($name) . '-' . now()->format('YmdHis') . '.' . $extension;

        $file->move($directory, $filename);

        $active = $this->activeFilenames(File::files($directory));
        $active[] = $filename;
        $dailyFacts = $this->dailyFactFilenames();
        $role = $request->input('role', 'rotating');
        if ($role === 'daily_fact') {
            $dailyFacts[] = $filename;
        }
        $this->saveMetadata($active, $dailyFacts);

        return response()->json([
            'name' => $filename,
            'url' => '/images/home/' . $filename,
            'active' => true,
            'role' => $role,
        ], 201);
    }

    public function update(Request $request, string $filename)
    {
        $request->validate([
            'active' => 'required|boolean',
            'role' => 'sometimes|in:rotating,daily_fact',
            'fact_text' => 'sometimes|nullable|string|max:140',
        ]);

        $safeName = basename($filename);
        $path = $this->directory() . DIRECTORY_SEPARATOR . $safeName;

        if (!File::exists($path)) {
            return response()->json(['message' => 'Image not found'], 404);
        }

        $files = File::files($this->directory());
        $active = collect($this->activeFilenames($files));

        if ($request->boolean('active')) {
            $active->push($safeName);
        } else {
            $active = $active->reject(fn($name) => $name === $safeName);
        }

        $dailyFacts = collect($this->dailyFactFilenames());
        if ($request->has('role')) {
            $dailyFacts = $dailyFacts->reject(fn($name) => $name === $safeName);
            if ($request->input('role') === 'daily_fact') {
                $dailyFacts->push($safeName);
            }
        }
        $factTexts = $this->factTexts();
        if ($request->has('fact_text')) {
            $factText = trim((string) $request->input('fact_text'));
            if ($factText === '') {
                unset($factTexts[$safeName]);
            } else {
                $factTexts[$safeName] = $factText;
            }
        }
        $this->saveMetadata($active->values()->toArray(), $dailyFacts->values()->toArray(), $factTexts);

        return response()->json(['message' => 'Image updated']);
    }

    public function destroy(string $filename)
    {
        $safeName = basename($filename);
        $path = $this->directory() . DIRECTORY_SEPARATOR . $safeName;

        if (!File::exists($path)) {
            return response()->json(['message' => 'Image not found'], 404);
        }

        File::delete($path);
        $active = collect($this->activeFilenames(File::files($this->directory())))
            ->reject(fn($name) => $name === $safeName)
            ->values()
            ->toArray();
        $dailyFacts = collect($this->dailyFactFilenames())
            ->reject(fn($name) => $name === $safeName)
            ->values()
            ->toArray();
        $factTexts = $this->factTexts();
        unset($factTexts[$safeName]);
        $this->saveMetadata($active, $dailyFacts, $factTexts);

        return response()->json(['message' => 'Image deleted']);
    }
}
