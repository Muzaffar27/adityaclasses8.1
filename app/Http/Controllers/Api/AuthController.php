<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StudentLearningActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;


class AuthController extends Controller
{
    // ── POST /api/register ────────────────────────────────────────────────────
    public function register(Request $request)
    {
        $data = $request->validate(User::NAME_RULES + [
            'email'    => 'required|email|unique:users,email',
            'grade_id' => 'required|integer|exists:grades,id',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create(User::nameAttributes($data) + [
                'email'    => $data['email'],
                'password' => Hash::make($data['password']),
                'role'     => 'student',
            ]);

            $user->studentProfile()->create(['grade_id' => $data['grade_id']]);

            return $user;
        });

        // 🔥 CREATE TOKEN
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user'  => $this->formatUser($user),
            'token' => $token,
        ], 201);
    }

    // ── POST /api/login ───────────────────────────────────────────────────────
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['Email not found.'],
            ]);
        }

        if (!Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Incorrect password.'],
            ]);
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        app(StudentLearningActivityService::class)->recordLogin($user);

        return response()->json([
            'user'  => $this->formatUser($user),
            'token' => $token,
        ]);
    }

    // ── POST /api/logout ──────────────────────────────────────────────────────
    public function logout(Request $request)
    {
        if ($request->user()?->currentAccessToken()) {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json([
            'message' => 'Logged out successfully.'
        ]);
    }

    // ── GET /api/me ───────────────────────────────────────────────────────────
    // Vue calls this on page load to restore the session from a saved token
    public function me(Request $request)
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateName(Request $request)
    {
        $user = $request->user();
        $user->update(User::nameAttributes($request->validate(User::NAME_RULES, [], ['last_name' => 'surname'])));

        return response()->json(['user' => $this->formatUser($user)])
            ->header('Cache-Control', 'private, no-store');
    }

    private function formatUser(User $user): array
    {
        if ($user->role === 'student') {
            $user->loadMissing('studentProfile.grade:id,name');
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'requires_name_confirmation' => $user->requiresNameConfirmation(),
            'email' => $user->email,
            'role' => $user->role,
            'tutor_tools' => $user->role === 'tutor' ? ($user->tutor_tools ?? User::TUTOR_TOOLS) : null,
            'created_at' => $user->created_at,
            'student_profile' => $user->role === 'student' ? $user->studentProfile : null,
        ];
    }
}
