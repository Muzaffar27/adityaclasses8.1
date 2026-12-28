<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HomepageContentController extends Controller
{
    public function show()
    {
        $path = $this->contentPath();

        if (!file_exists($path)) {
            return response()->json([
                'demo' => [
                    'title' => '',
                    'videos' => [],
                ],
                'footer' => [],
            ]);
        }

        return response()->json(
            json_decode(file_get_contents($path), true) ?: []
        );
    }

    public function save(Request $request)
    {
        $changes = $request->validate(['demo' => 'sometimes|array', 'footer' => 'sometimes|array']);
        abort_if(!$changes, 422);
        foreach (['demo' => 'demoVideos', 'footer' => 'footerContent'] as $key => $tool) {
            if (isset($changes[$key])) abort_unless($request->user()->canUseTutorTool($tool), 403);
        }
        $content = array_replace($this->show()->getData(true), $changes);
        file_put_contents(
            $this->contentPath(),
            json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX
        );

        return response()->json(['status' => 'saved']);
    }

    private function contentPath(): string
    {
        return config_path('homepage_content.json');
    }
}
