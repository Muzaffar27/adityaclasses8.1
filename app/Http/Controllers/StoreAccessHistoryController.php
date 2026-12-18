<?php

namespace App\Http\Controllers;

use App\Models\LessonAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StoreAccessHistoryController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        $currentYear = now()->year;
        $data = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2000', 'max:'.$currentYear],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $year = (int) ($data['year'] ?? $currentYear);

        $subjects = DB::table('store_subject_requests as requests')
            ->join('users', 'users.id', '=', 'requests.user_id')
            ->where(function ($query) {
                $query->where('requests.status', '!=', 'refused')
                    ->orWhere('requests.grade_name', '!=', 'Grade not assigned');
            })
            ->select('requests.id', 'users.name as student_name', 'requests.title', 'requests.grade_name',
                'requests.duration_months', 'requests.requested_price', 'requests.status', 'requests.source', 'requests.created_at')
            ->selectRaw("'subject' as kind");
        $packages = DB::table('package_access_requests as requests')
            ->join('users', 'users.id', '=', 'requests.user_id')
            ->whereRaw('COALESCE(requests.submitted_source, requests.source) = ?', [LessonAccess::STORE])
            ->select('requests.id', 'users.name as student_name', 'requests.package_name as title', 'requests.grade_name',
                'requests.duration_months', 'requests.requested_price', 'requests.status', 'requests.source', 'requests.created_at')
            ->selectRaw("'package' as kind");

        $history = DB::query()->fromSub($subjects->unionAll($packages), 'history');
        $earliest = (clone $history)->min('created_at');
        $firstYear = $earliest ? min($currentYear, Carbon::parse($earliest)->year) : $currentYear;
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $history->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addYear());
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $history->where(function ($query) use ($pattern) {
                $query->whereRaw('LOWER(student_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(title) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(grade_name) LIKE ?', [$pattern]);
            });
        }

        $page = $history->orderByDesc('created_at')->orderByDesc('kind')->orderByDesc('id')->paginate(10);

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'year' => $year,
                'years' => range($currentYear, $firstYear),
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ], 200, ['Cache-Control' => 'private, no-store']);
    }
}
