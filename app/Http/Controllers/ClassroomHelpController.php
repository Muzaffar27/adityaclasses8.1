<?php

namespace App\Http\Controllers;

use App\Services\ClassroomHelp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassroomHelpController extends Controller
{
    private function response(array $data)
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request)
    {
        abort_unless($request->user()->role === 'student', 403);
        $query = DB::table('class_question_activity as a')->join('class_explanations as e', 'e.activity_id', 'a.id')
            ->where('a.student_id', $request->user()->id)->orderByDesc('e.id');
        if ($request->has('attempt')) $query->where('a.attempt', $request->query('attempt'));
        $page = $query->paginate(20, ['a.attempt','a.type','a.number','e.id','e.created_at','e.state']);
        return $this->response(['items' => $page->items(), 'more' => $page->hasMorePages()]);
    }

    public function question(Request $request, string $type, string $attempt, int $number, ClassroomHelp $help)
    {
        $actor = $request->user();
        $staff = in_array($actor->role, ['admin','tutor'], true);
        if ($staff) abort_unless($actor->canUseTutorTool('liveClass'), 403);
        abort_unless($staff || $actor->role === 'student', 403);
        $question = $help->inspect($type, $attempt, $number);
        $student = $question['student_id'];
        if (!$staff) abort_unless($actor->id === $student, 404);
        $membership = DB::table('tutor_group_members as m')->join('tutor_groups as g', 'm.group_id', 'g.id')
            ->join('users as u', 'm.student_id', 'u.id')->where('u.role','student')->where('m.student_id', $student);
        if ($staff) {
            $membership->where('g.tutor_id', $actor->id)->where('g.id', $request->integer('group'));
            abort_unless($membership->exists(), 404);
        }
        $scope = ['student_id' => $student, 'type' => $type, 'attempt' => $attempt, 'number' => $number];
        $activities = DB::table('class_question_activity')->where($scope);
        if ($request->isMethod('post')) {
            if (!$staff) abort_unless($membership->exists(), 403);
            $action = $request->validate(['action' => 'required|string'])['action'];
            abort_unless(in_array($action, $staff ? ['resolve','invite','send','draw','end'] : ['raise','lower','join','draw','end'], true), 403);
            abort_unless($question['active'] || in_array($action, ['end','resolve','lower'], true), 409, 'This test is finished.');
            DB::transaction(function () use ($request,$activities,$scope,$staff,$actor,$action,$question) {
                DB::table('class_question_activity')->insertOrIgnore($scope + ['created_at' => now(), 'updated_at' => now()]);
                $row = (clone $activities)->lockForUpdate()->first();
                abort_unless($row, 404);
                if (in_array($action, ['raise','lower','resolve'], true)) {
                    $activities->update(['requested_at' => $action === 'raise' ? ($row->requested_at ?? now()) : null]);
                    return;
                }
                $boards = DB::table('class_explanations')->where('activity_id', $row->id);
                $open = (clone $boards)->whereIn('state', ['invited','joined'])->first();
                if (in_array($action, ['send','invite'], true)) {
                    abort_if($open, 409, 'An explanation is already open for this question.');
                    $data = $request->validate(['note' => 'nullable|string|max:2000', 'ink' => 'present|array']);
                    $this->validateInk($data['ink'], true);
                    abort_if($action === 'send' && !$data['ink'] && empty(trim($data['note'] ?? '')), 422, 'Write a note or draw a correction first.');
                    // A plain invitation can safely use the newest save. Marks and notes must stay on the reviewed draft.
                    $plainInvite = $action === 'invite' && !$data['ink'] && !isset($data['note']);
                    abort_unless($plainInvite || $request->input('draft_hash') === $this->fingerprint($question['draft']), 409,
                        'The student saved new work. Refresh to check your marks before sending.');
                    DB::table('class_explanations')->insert([
                        'activity_id' => $row->id, 'tutor_id' => $actor->id, 'note' => $data['note'] ?? null,
                        'snapshot' => json_encode($question['draft'], JSON_THROW_ON_ERROR),
                        'tutor_ink' => json_encode($data['ink'], JSON_THROW_ON_ERROR),
                        'state' => $action === 'invite' ? 'invited' : 'saved', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $activities->update(['requested_at' => null]);
                    return;
                }
                abort_unless($open && $open->id === $request->integer('board'), 409, 'This explanation has ended.');
                if ($staff) abort_unless($open->tutor_id === $actor->id, 403);
                $update = ['updated_at' => now()];
                if ($action === 'draw') {
                    abort_unless($open->state === 'joined', 409, 'Wait for the student to join.');
                    $side = $staff ? 'tutor' : 'student';
                    $data = $request->validate(['revision' => 'required|integer|min:0', 'ink' => 'present|array']);
                    $this->validateInk($data['ink'], $staff);
                    $key = $side.'_revision';
                    abort_unless($open->$key === (int) $data['revision'], 409, 'Newer marks were saved. Reopen this explanation.');
                    $update[$key] = $open->$key + 1;
                    $update[$side.'_ink'] = json_encode($data['ink'], JSON_THROW_ON_ERROR);
                } else {
                    if ($action === 'join' && $open->state === 'joined') return;
                    $update['state'] = $action === 'join' ? 'joined' : 'saved';
                }
                $boards->where('id', $open->id)->update($update);
                if ($action === 'end') $activities->update(['requested_at' => null]);
            }, 3);
        }

        $activity = $activities->first();
        $boards = DB::table('class_explanations')->where('activity_id', $activity?->id)
            ->when($staff, fn ($q) => $q->where('tutor_id', $actor->id))->orderByDesc('id');
        $list = (clone $boards)->get(['id','state','created_at']);
        $board = $request->integer('view') ? $boards->where('id', $request->integer('view'))->first() : $boards->first();
        abort_if($request->integer('view') && !$board, 404);
        $result = $question + [
            'seconds' => $activity?->seconds ?? 0, 'visits' => $activity?->visits ?? 0, 'requested' => (bool)$activity?->requested_at,
            'draft_hash' => $this->fingerprint($question['draft']), 'boards' => $list,
            'board' => $board ? $help->board($board) : null,
        ];
        $version = $this->fingerprint($result);
        // Authorize a short-lived invitation preview only after the board is saved.
        $secret = config('classroom.secret');
        if (($action ?? null) === 'invite' && $board?->state === 'invited' && strlen((string) $secret) >= 32) {
            $proof = implode('.', ['invite', 'g'.$request->integer('group'), $actor->id, $student,
                $attempt, $number, $board->id, time() + 20]);
            $result['invite_ticket'] = $proof.'.'.hash_hmac('sha256', $proof, $secret);
        }
        return $this->response($request->query('known') === $version ? ['unchanged' => true] : $result + ['version' => $version]);
    }

    private function fingerprint(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function validateInk(array $ink, bool $staff): void
    {
        $count = 0;
        $valid = array_is_list($ink) && count($ink) <= 250;
        foreach ($ink as $stroke) {
            $points = $stroke['points'] ?? null;
            if (!$valid || !is_array($stroke) || count($stroke) !== 3 || !is_int($stroke['page'] ?? null)
                || $stroke['page'] < 0 || $stroke['page'] > 4
                || !in_array($stroke['color'] ?? null, $staff ? ['red','green','highlight'] : ['blue'], true)
                || !is_array($points) || !array_is_list($points) || !$points || ($count += count($points)) > 6000) {
                $valid = false;
                break;
            }
            foreach ($points as $point) {
                if (!is_array($point) || !array_is_list($point) || count($point) !== 2) { $valid = false; break 2; }
                foreach ($point as $coordinate) {
                    if (!is_int($coordinate) || $coordinate < 0 || $coordinate > 1000) { $valid = false; break 3; }
                }
            }
        }
        if (!$valid) throw ValidationException::withMessages(['ink' => 'Invalid marks or board full. Undo a mark or start a new explanation.']);
    }
}
