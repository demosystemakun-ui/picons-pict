<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    /**
     * Display a listing of departments.
     */
    public function index(Request $request)
    {
        $departments = Department::with(['parent:id,code,name'])
            ->withCount(['users', 'children'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = $request->string('q');
                $q->where(function ($w) use ($search) {
                    $w->where('code', 'like', "%{$search}%")
                      ->orWhere('name', 'like', "%{$search}%")
                      ->orWhere('cost_center', 'like', "%{$search}%")
                      ->orWhere('report_group', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($q) =>
                $q->where('is_active', $request->status === 'active')
            )
            ->when($request->filled('report_group'), fn ($q) =>
                $q->where('report_group', $request->report_group)
            )
            ->when($request->filled('type'), fn ($q) =>
                $q->where('type', $request->type)
            )
            ->orderByRaw('parent_id IS NOT NULL ASC')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $reportGroups = Department::query()
            ->whereNotNull('report_group')
            ->distinct()
            ->orderBy('report_group')
            ->pluck('report_group');

        $parents = Department::orderByRaw('parent_id IS NOT NULL ASC')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'parent_id']);

        return view('master.departments.index', compact('departments', 'reportGroups', 'parents'));
    }

    /**
     * Store a newly created department.
     */
    public function store(Request $request)
    {
        $validated = $this->validateDepartment($request);

        $validated['is_active'] = $request->has('is_active')
            ? $request->boolean('is_active')
            : true;

        $validated = $this->normalizeDepartmentData($validated, $request);

        Department::create($validated);

        return back()->with('success', 'Department created successfully.');
    }

    /**
     * Update the specified department.
     */
    public function update(Request $request, Department $department)
    {
        $validated = $this->validateDepartment($request, $department);

        $validated['is_active'] = $request->has('is_active')
            ? $request->boolean('is_active')
            : $department->is_active;

        $validated = $this->normalizeDepartmentData($validated, $request, $department);

        if (!empty($validated['parent_id'])) {
            if ((int) $validated['parent_id'] === $department->id) {
                return back()->withErrors([
                    'parent_id' => 'Department cannot be its own parent.',
                ])->withInput();
            }

            if ($department->children()->where('id', $validated['parent_id'])->exists()) {
                return back()->withErrors([
                    'parent_id' => 'Cannot set a child department as parent.',
                ])->withInput();
            }
        }

        $department->update($validated);

        return back()->with('success', 'Department updated successfully.');
    }

    /**
     * Remove the specified department.
     */
    public function destroy(Department $department)
    {
        if ($department->users()->exists()) {
            return back()->withErrors([
                'delete' => 'Cannot delete: this department is still assigned to one or more users.',
            ]);
        }

        if ($department->children()->exists()) {
            return back()->withErrors([
                'delete' => 'Cannot delete: this department still has sub-departments (children).',
            ]);
        }

        // Cek aman hanya jika model & method relasinya benar-benar ada
        if (class_exists(\App\Models\ProcurementRequest::class)
            && method_exists($department, 'procurementRequests')
            && $department->procurementRequests()->exists()) {
            return back()->withErrors([
                'delete' => 'Cannot delete: this department is referenced by procurement requests.',
            ]);
        }

        if (class_exists(\App\Models\InventoryStock::class)
            && method_exists($department, 'inventoryStocks')
            && $department->inventoryStocks()->exists()) {
            return back()->withErrors([
                'delete' => 'Cannot delete: this department still has inventory stocks.',
            ]);
        }

        $department->delete();

        return back()->with('success', 'Department deleted successfully.');
    }

    /* ═══════════════════════════════════════════════════════════════
       HELPERS
    ═══════════════════════════════════════════════════════════════ */

    private function validateDepartment(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'code' => [
                'required',
                'string',
                'max:20',
                $department
                    ? Rule::unique('departments', 'code')->ignore($department->id)
                    : Rule::unique('departments', 'code'),
            ],
            'name'          => ['required', 'string', 'max:255'],
            'cost_center'   => ['nullable', 'string', 'max:50'],
            'parent_id'     => ['nullable', 'integer', 'exists:departments,id'],
            'report_group'  => ['nullable', 'string', 'max:50'],
            'type'          => ['nullable', Rule::in(['parent', 'division', 'admin'])],
            'is_admin_only' => ['nullable', 'boolean'],
            'is_active'     => ['nullable', 'boolean'],
        ]);
    }

    private function normalizeDepartmentData(array $data, Request $request, ?Department $department = null): array
    {
        $code = strtoupper(trim($data['code']));
        $data['code'] = $code;

        $opsId = Department::whereRaw('UPPER(TRIM(code)) = ?', ['OPS'])->value('id');

        if ($code === 'OPS') {
            $data['parent_id']     = null;
            $data['report_group']  = 'OPS';
            $data['type']          = 'parent';
            $data['is_admin_only'] = false;

            return $data;
        }

        $data['parent_id'] = $request->filled('parent_id')
            ? (int) $data['parent_id']
            : ($department?->parent_id ?? $opsId);

        $isAdmin = $request->boolean('is_admin_only') || $code === 'OFC';

        $data['is_admin_only'] = $isAdmin;
        $data['type'] = $data['type'] ?? ($isAdmin ? 'admin' : 'division');

        if ($isAdmin) {
            $data['type'] = 'admin';
        } elseif (($data['type'] ?? 'division') === 'parent') {
            $data['type'] = 'division';
        }

        $reportGroup = trim((string) ($data['report_group'] ?? ''));

        if ($reportGroup === '') {
            if (in_array($code, ['EXP', 'INT'], true)) {
                $reportGroup = 'EXIM';
            } elseif ($code === 'OFC') {
                $reportGroup = 'OFFICE';
            } else {
                $reportGroup = $code;
            }
        }

        if (in_array($code, ['EXP', 'INT'], true)) {
            $reportGroup = 'EXIM';
        }

        $data['report_group'] = strtoupper($reportGroup);

        return $data;
    }
}