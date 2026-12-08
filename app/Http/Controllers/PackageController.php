<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Services\PackageEnrollmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackageController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum')->only(['store', 'update']);
    }

    private function validatedPackage(Request $request): array
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);

        return $request->validate([
            'name' => 'required|string',
            'grade_id' => 'required|exists:grades,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'whole_package' => 'sometimes|boolean',
            'group_in_my_courses' => 'sometimes|boolean',
            'my_courses_group_name' => 'nullable|string|max:100',
            'base_price' => 'required|numeric|min:0',
            'three_month_price' => 'required|numeric|min:0',
            'six_month_price' => 'required|numeric|min:0',
            'twelve_month_price' => 'required|numeric|min:0',
            'three_month_discount_percent' => 'nullable|numeric|min:0|max:100',
            'six_month_discount_percent' => 'nullable|numeric|min:0|max:100',
            'twelve_month_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items' => 'required|array|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.three_month_price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'items.*.six_month_price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'items.*.twelve_month_price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'items.*.three_month_discount_percent' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'items.*.six_month_discount_percent' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'items.*.twelve_month_discount_percent' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'items.*.grade_id' => 'nullable|exists:grades,id',
            'items.*.subjects' => 'required|array|min:1',
            'items.*.subjects.*' => 'required|exists:subjects,id',
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedPackage($request);
        return $this->savePackage(new Package, $data + ['subject_id' => null]);
    }

    public function update(Request $request, $id)
    {
        $data = $this->validatedPackage($request);
        return $this->savePackage(Package::findOrFail($id), $data);
    }

    private function savePackage(Package $package, array $data)
    {
        return DB::transaction(function () use ($package, $data) {
            $updating = $package->exists;
            if ($updating) {
                $package = Package::query()->lockForUpdate()->findOrFail($package->id);
            }
            $items = $data['items'];
            $wholePackage = (bool) ($data['whole_package'] ?? $package->whole_package);
            if ($wholePackage) {
                validator($data, [
                    'three_month_price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
                    'six_month_price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
                    'twelve_month_price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
                ])->validate();
                if ((array_key_exists('subject_id', $data) ? $data['subject_id'] : $package->subject_id) !== null) {
                    throw ValidationException::withMessages(['subject_id' => 'Choose No main subject to sell all included subjects together.']);
                }
                $scopes = collect($items)->flatMap(fn ($item) => collect($item['subjects'])
                    ->map(fn ($subject) => ($item['grade_id'] ?? $data['grade_id']).':'.$subject));
                if ($scopes->duplicates()->isNotEmpty()) {
                    throw ValidationException::withMessages(['items' => 'Include each subject only once per grade.']);
                }
            }
            $existing = $package->exists ? $package->items()->get() : collect();
            unset($data['items']);
            foreach (['three_month', 'six_month', 'twelve_month'] as $term) {
                $data[$term.'_discount_percent'] = $wholePackage ? 0 : ($data[$term.'_discount_percent'] ?? 0);
            }
            $data['total_price'] = $data['base_price'] + array_sum(array_column($items, 'price'));
            $package->fill($data)->save();
            $package->items()->delete();
            foreach ($items as $item) {
                foreach ($item['subjects'] as $subjectId) {
                    $gradeId = $item['grade_id'] ?? $data['grade_id'];
                    $previous = $existing->first(fn ($row) => $row->subject_id == $subjectId && $row->grade_id == $gradeId);
                    $pricing = [];
                    foreach (['three_month', 'six_month', 'twelve_month'] as $term) {
                        foreach (['_price', '_discount_percent'] as $suffix) {
                            $field = $term.$suffix;
                            $pricing[$field] = $wholePackage ? null : (array_key_exists($field, $item) ? $item[$field] : $previous?->{$field});
                        }
                    }
                    $package->items()->create(array_merge([
                        'subject_id' => $subjectId,
                        'grade_id' => $item['grade_id'] ?? $data['grade_id'],
                        'price' => $item['price'] / count($item['subjects']),
                        'type' => 'subject',
                    ], $pricing));
                }
            }
            $package->load('items');
            if ($updating && $wholePackage) {
                app(PackageEnrollmentService::class)->syncAddedSubjects($package);
            }

            return response()->json($package);
        });
    }

    public function index(Request $request)
    {
        $request->validate([
            'grade_id' => 'required|exists:grades,id',
            'subject_id' => 'nullable|exists:subjects,id',
        ]);

        $packages = Package::with(['subject', 'items.subject'])
            ->where('grade_id', $request->grade_id)
            ->when($request->subject_id, function ($q) use ($request) {
                $q->where(function ($query) use ($request) {
                    $query->where('subject_id', $request->subject_id)
                        ->orWhere(function ($bundle) use ($request) {
                            $bundle->whereNull('subject_id')
                                ->whereHas('items', fn ($items) => $items->where('subject_id', $request->subject_id));
                        });
                });
            })
            ->get();

        return response()->json($packages);
    }

    public function show($id)
    {
        return Package::with('items')->findOrFail($id);
    }

    public function adminIndex()
    {
        return Package::with(['grade', 'subject', 'items.subject', 'items'])
            ->orderBy('id', 'desc')
            ->get();
    }

    public function destroy($id)
    {
        $package = Package::findOrFail($id);
        $package->delete();

        return response()->json([
            'message' => 'Package deleted successfully',
        ]);
    }
}
