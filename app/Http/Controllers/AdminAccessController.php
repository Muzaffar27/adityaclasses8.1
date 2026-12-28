<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminAccessController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $accounts = User::whereKeyNot($request->user()->id)
            ->whereIn('role', ['student', 'tutor', 'admin'])
            ->orderByRaw("CASE role WHEN 'tutor' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")
            ->orderBy('name')->orderBy('id')->get(['id','name','email','role','tutor_tools']);

        return response()->json(['accounts' => $accounts])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $account)
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' && $actor->id !== $account, 403);
        $input = $request->validate([
            'role' => 'required|in:student,tutor,admin',
            'previous_role' => 'required|in:student,tutor,admin',
            'tutor_tools' => 'present|array|max:'.count(User::TUTOR_TOOLS),
            'tutor_tools.*' => ['string','distinct', Rule::in(User::TUTOR_TOOLS)],
        ]);
        $user = DB::transaction(function () use ($actor, $account, $input) {
            $users = User::whereKey([$actor->id, $account])->orderBy('id')->lockForUpdate()
                ->get(['id','name','email','role','tutor_tools'])->keyBy('id');
            abort_unless($users->get($actor->id)?->role === 'admin', 403);
            $user = $users->get($account);
            abort_unless($user, 404);
            abort_unless($user->role === $input['previous_role'], 409, 'This role changed. Reload before editing it.');
            $user->role = $input['role'];
            $user->tutor_tools = $user->role === 'tutor' ? array_values($input['tutor_tools']) : null;
            // A session opened before promotion must not inherit elevated privileges.
            if ($user->isDirty('role')) $user->tokens()->delete();
            $user->save();
            return $user;
        }, 3);

        return response()->json(['account' => $user->only('id','name','email','role','tutor_tools')])
            ->header('Cache-Control', 'private, no-store');
    }
}
