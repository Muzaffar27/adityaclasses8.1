<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassroomSocketController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $student = $user->role === 'student';
        abort_unless($student || $user->canUseTutorTool('liveClass'), 403);
        $input = $request->validate([
            'group' => 'sometimes|integer|min:1|prohibits:board',
            'board' => 'sometimes|integer|min:1',
        ]);
        $url = config('classroom.url');
        $secret = config('classroom.secret');
        $headers = ['Cache-Control' => 'private, no-store'];
        if (!$url || strlen((string) $secret) < 32 ||
            (!str_starts_with($url, 'wss://') && !(app()->environment('local', 'testing')
                && preg_match('#^ws://(localhost|127\\.0\\.0\\.1):[0-9]+$#D', $url)))) {
            return response()->json(['tickets' => []], 200, $headers);
        }

        $groups = DB::table('tutor_groups as g')->join('tutor_group_members as m', 'm.group_id', 'g.id');
        $firstGroup = config('classroom.first_group_only') ? DB::table('tutor_groups')->min('id') : null;
        if (config('classroom.first_group_only') && !$firstGroup) {
            return response()->json(['tickets' => []], 200, $headers);
        }
        if ($firstGroup) $groups->where('g.id', $firstGroup);
        if (isset($input['board'])) {
            $board = DB::table('class_explanations as b')
                ->join('class_question_activity as a', 'a.id', 'b.activity_id')
                ->where('b.id', $input['board'])->where('b.state', 'joined')
                ->where($student ? 'a.student_id' : 'b.tutor_id', $user->id)
                ->first(['a.student_id', 'b.tutor_id', 'b.id']);
            abort_unless($board && $groups->where('g.tutor_id', $board->tutor_id)
                ->where('m.student_id', $board->student_id)->exists(), 403);
            $rooms = ['b'.$board->id];
        } elseif ($student) {
            $rooms = $groups->where('m.student_id', $user->id)
                ->when(isset($input['group']), fn ($q) => $q->where('g.id', $input['group']))
                ->pluck('g.id')->map(fn ($id) => 'g'.$id)->all();
        } else {
            if ($firstGroup && (int) ($input['group'] ?? 0) !== (int) $firstGroup) {
                return response()->json(['tickets' => []], 200, $headers);
            }
            $group = DB::table('tutor_groups')->where('tutor_id', $user->id)
                ->where('id', $input['group'] ?? 0)->first();
            abort_unless($group, 403);
            $rooms = ['g'.$group->id];
        }

        $expires = time() + 300;
        $tickets = array_map(function ($room) use ($user, $student, $expires, $secret) {
            $payload = implode('.', [$room, $student ? 's' : 't', $user->id, $expires]);
            return $payload.'.'.hash_hmac('sha256', $payload, $secret);
        }, $rooms);
        return response()->json(['url' => $url, 'tickets' => $tickets], 200, $headers);
    }
}
