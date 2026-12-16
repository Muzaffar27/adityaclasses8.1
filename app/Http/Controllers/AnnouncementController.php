<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

class AnnouncementController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store'];

    private function read(): array
    {
        $path = config_path('announcement.json');
        $data = File::exists($path) ? json_decode(File::get($path, true), true, 512, JSON_THROW_ON_ERROR) : [];
        $data += ['enabled' => false, 'title' => '', 'body' => '', 'type' => 'warning',
            'unit' => 'none', 'duration' => null, 'expires_at' => null];
        if ($data['expires_at'] && now()->gte(Carbon::parse($data['expires_at']))) {
            $data['enabled'] = false;
        }
        return $data;
    }

    public function show()
    {
        $data = $this->read();
        return response()->json($data['enabled'] ? [
            'enabled' => true, 'title' => $data['title'], 'body' => $data['body'], 'type' => $data['type'],
            'expires_at' => $data['expires_at'], 'server_time' => now()->toISOString(),
        ] : ['enabled' => false], 200, self::HEADERS);
    }

    private function staff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }

    public function edit(Request $request)
    {
        $this->staff($request);
        return response()->json($this->read(), 200, self::HEADERS);
    }

    public function save(Request $request)
    {
        $this->staff($request);
        $input = $request->validate([
            'enabled' => 'required|boolean',
            'title' => 'required_if:enabled,true|nullable|string|max:200',
            'body' => 'required_if:enabled,true|nullable|string|max:5000',
            'type' => 'sometimes|in:default,warning,success,danger',
            'unit' => 'required|in:none,hours,days,months',
            'duration' => 'exclude_if:unit,none|required|integer|min:1|max:999',
        ]);
        $input['enabled'] = $request->boolean('enabled');
        $input['expires_at'] = null;
        if ($input['enabled'] && $input['unit'] !== 'none') {
            $amount = (int) $input['duration'];
            $start = now('Indian/Mauritius');
            $input['expires_at'] = (match ($input['unit']) {
                'hours' => $start->addHours($amount),
                'days' => $start->addDays($amount),
                'months' => $start->addMonthsNoOverflow($amount),
            })->toISOString();
        }

        $json = json_encode($input, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        abort_unless(File::put(config_path('announcement.json'), $json, true) === strlen($json), 500);
        return response()->json($input, 200, self::HEADERS);
    }
}
