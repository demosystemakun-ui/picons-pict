<?php

namespace App\Http\Controllers;

use App\Exports\StockUsageExport;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentStock;
use App\Models\Item;
use App\Models\StockIn;
use App\Models\StockUsage;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

class InventoryStockController extends Controller
{
    private const MIN_SCORE = 60;

    /** Kode departemen yang mewakili tiap grup (dipakai dropdown, tombol QR & mapping lama department_id). */
    private const GROUP_CODES = [
        'exim'     => ['EXP', 'INT'],
        'domestic' => ['DOM'],
        'office'   => ['OFC'],
    ];

    private const GROUP_LABELS = [
        'exim'     => 'Exim / International',
        'domestic' => 'Domestic',
        'office'   => 'Office',
    ];

    private const FIELD_ALIASES = [
        'department' => [
            'departemen', 'department', 'dept', 'dep', 'unit kerja', 'divisi', 'division',
            'bagian', 'seksi', 'section', 'nama departemen', 'nama dept',
        ],
        'item_name' => [
            'nama barang item', 'nama barang', 'nama item', 'nama produk', 'nama material',
            'item name', 'item description', 'description', 'deskripsi', 'barang', 'brg',
            'item', 'produk', 'product', 'material',
        ],
        'item_code' => [
            'kode item', 'kode barang', 'kd item', 'kd brg', 'kode', 'sku', 'item code',
            'part number', 'part no', 'no barang', 'id barang', 'kode material', 'material code',
        ],
        'stock' => [
            'sisa stok', 'stok akhir', 'stok', 'stock', 'jumlah', 'qty on hand', 'qty',
            'quantity', 'on hand', 'saldo', 'sisa',
        ],
    ];

    /**
     * Super Admin & Admin (Rangga) dapat mengakses seluruh divisi.
     */
    private function isPrivileged(): bool
    {
        $user = auth()->user();

        return $user && $user->hasAnyRole(['Super Admin', 'Admin']);
    }

    /**
     * Pengelompokan seluruh divisi aktif ke dalam 3 grup utama:
     * - domestic : DOM
     * - office   : OFC (atau divisi bertipe admin / admin-only)
     * - exim     : SEMUA sisanya di bawah Operations, TERMASUK departemen Operations (OPS) itu sendiri,
     *              karena stok yang tercatat atas nama "Operations" adalah stok operasional Exim/International
     *              (EXP/INT, HSE, FEM, PFSO, SHP, IT, dll.).
     */
   private function resolveDivisionGroups(): array
{
    $departments = Department::where('is_active', true)->get();

    $domesticIds = $departments->filter(fn ($d) =>
        strtoupper(trim((string) $d->code)) === 'DOM'
        || strtoupper(trim((string) $d->report_group)) === 'DOMESTIC'
    )->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

    $officeIds = $departments->filter(fn ($d) =>
        strtoupper(trim((string) $d->code)) === 'OFC'
        || strtoupper(trim((string) $d->report_group)) === 'OFFICE'
    )->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

    $eximIds = $departments->filter(fn ($d) =>
        strtoupper(trim((string) $d->code)) === 'EXP'
        || strtoupper(trim((string) $d->report_group)) === 'EXIM'
    )->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

    return [
        'exim'     => $eximIds,
        'domestic' => $domesticIds,
        'office'   => $officeIds,
    ];
}

public function quickStoreItem(Request $request)
{
    $validated = $request->validate([
        'item_code'   => 'required|string|max:50|unique:items,item_code',
        'item_name'   => 'required|string|max:255',
        'category_id' => 'required|exists:categories,id',
        'unit_id'     => 'required|exists:units,id',
    ], [
        'item_code.unique'     => 'Kode barang sudah digunakan.',
        'item_code.required'   => 'Kode barang wajib diisi.',
        'item_name.required'   => 'Nama barang wajib diisi.',
        'category_id.required' => 'Kategori wajib dipilih.',
        'unit_id.required'     => 'Satuan wajib dipilih.',
    ]);

    $item = Item::create([
        'item_code'     => $validated['item_code'],
        'item_name'     => $validated['item_name'],
        'category_id'   => $validated['category_id'],
        'unit_id'       => $validated['unit_id'],
        'minimum_stock' => 0,
        'current_stock' => 0,
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Barang baru berhasil ditambahkan.',
        'item'    => $item,
    ]);
}




    /**
     * Daftar department_id milik grup divisi user sendiri (untuk input/import stok).
     * Mengembalikan null jika Super Admin / Admin.
     */
    private function ownGroupDepartmentIds(): ?array
    {
        if ($this->isPrivileged()) {
            return null;
        }

        $user       = auth()->user();
        $userDeptId = (int) ($user?->department_id ?? 0);
        $groups     = $this->resolveDivisionGroups();

        if (in_array($userDeptId, $groups['domestic'], true)) {
            return $groups['domestic'];
        }

        if (in_array($userDeptId, $groups['office'], true)) {
            return $groups['office'];
        }

        return $groups['exim'];
    }

    /**
     * Daftar department_id yang boleh dilihat & dipakai (Use Item / Scan QR):
     * Grup divisi sendiri + Office (OFC).
     * Mengembalikan null jika Super Admin / Admin.
     */
    private function usableDepartmentIds(): ?array
    {
        if ($this->isPrivileged()) {
            return null;
        }

        $ownIds = $this->ownGroupDepartmentIds() ?? [];
        $groups = $this->resolveDivisionGroups();

        return array_values(array_unique(array_merge($ownIds, $groups['office'])));
    }


        /**
     * Helper untuk menyelesaikan filter departemen/grup menjadi array ID department.
     */
    private function resolveFilterDepartmentIds(Request $request, array $groups, ?array $usableIds = null): ?array
    {
        if ($request->filled('group')) {
            $groupKey = strtolower(trim((string) $request->group));
            if (isset($groups[$groupKey])) {
                return $usableIds !== null
                    ? array_values(array_intersect($groups[$groupKey], $usableIds))
                    : $groups[$groupKey];
            }
        }

        if ($request->filled('department_id')) {
            $deptId = (int) $request->department_id;
            $code   = strtoupper(trim((string) (Department::where('id', $deptId)->value('code') ?? '')));

            $mapped = match ($code) {
                'EXP'   => $groups['exim'],
                'DOM'   => $groups['domestic'],
                'OFC'   => $groups['office'],
                default => [$deptId],
            };

            return $usableIds !== null
                ? array_values(array_intersect($mapped, $usableIds))
                : $mapped;
        }

        return null;
    }

    /* ═══════════════════════════════════════════════════════════════
       INDEX
    ═══════════════════════════════════════════════════════════════ */
    public function index(Request $request)
    {
        $isPrivileged = $this->isPrivileged();
        $usableIds    = $this->usableDepartmentIds();
        $groups       = $this->resolveDivisionGroups();

        $periodType = $request->get('period_type', 'daily');
        if (!in_array($periodType, ['daily', 'monthly', 'yearly'], true)) {
            $periodType = 'daily';
        }

        $rawValue = (string) $request->get('period_value', now()->format('Y-m-d'));

        switch ($periodType) {
            case 'yearly':
                $periodValue = preg_match('/^\d{4}/', $rawValue) ? substr($rawValue, 0, 4) : now()->format('Y');
                break;
            case 'monthly':
                $periodValue = preg_match('/^\d{4}-\d{2}/', $rawValue) ? substr($rawValue, 0, 7) : now()->format('Y-m');
                break;
            default:
                $periodValue = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawValue)
                    ? $rawValue
                    : (preg_match('/^\d{4}-\d{2}$/', $rawValue) ? $rawValue . '-01' : now()->format('Y-m-d'));
        }

        $query     = DepartmentStock::with(['department', 'item']);
        $statsBase = DepartmentStock::query();

        $filteredIds = $this->resolveFilterDepartmentIds($request, $groups, $isPrivileged ? null : $usableIds);

        if (! $isPrivileged) {
            $query->whereIn('department_id', $usableIds);
            $statsBase->whereIn('department_id', $usableIds);

            $departments = Department::where('is_active', true)
                ->whereIn('id', $usableIds)
                ->whereIn('code', ['EXP', 'INT', 'DOM', 'OFC'])
                ->orderBy('name')
                ->get();
        } else {
            $departments = Department::where('is_active', true)
                ->whereIn('code', ['EXP', 'INT', 'DOM', 'OFC'])
                ->orderBy('name')
                ->get();
        }

        if ($filteredIds !== null) {
            $query->whereIn('department_id', $filteredIds);
            $statsBase->whereIn('department_id', $filteredIds);
        }

        /* ── Pilihan filter grup (Exim / Domestic / Office) + jumlah baris stok masing-masing ── */
        $groupOptions = [];
        foreach (self::GROUP_LABELS as $key => $label) {
            $ids = $groups[$key] ?? [];
            if (! $isPrivileged) {
                $ids = array_values(array_intersect($ids, $usableIds ?? []));
            }

            $groupOptions[] = [
                'key'   => $key,
                'label' => $label,
                'count' => empty($ids) ? 0 : DepartmentStock::whereIn('department_id', $ids)->count(),
            ];
        }

        $selectedGroup = strtolower(trim((string) $request->input('group', '')));
        if (! isset($groups[$selectedGroup])) {
            $selectedGroup = '';
        }
        if ($selectedGroup === '' && $request->filled('department_id')) {
            $selectedGroup = (string) ($this->groupKeyFromCode(
                (string) (Department::where('id', (int) $request->department_id)->value('code') ?? '')
            ) ?? '');
        }

        /* ── Departemen untuk tombol "Cetak QR Lemari" ── */
        $qrDepartmentId = null;
        if ($selectedGroup !== '') {
            $codes = self::GROUP_CODES[$selectedGroup] ?? [];
            if (! empty($codes)) {
                $qrDepartmentId = Department::whereRaw(
                    'UPPER(TRIM(code)) IN (' . implode(',', array_fill(0, count($codes), '?')) . ')',
                    $codes
                )->value('id');
            }
        } elseif ($request->filled('department_id')) {
            $qrDepartmentId = (int) $request->department_id;
        }

        if ($request->filled('search')) {
            $term = trim($request->search);
            $query->where(function ($q) use ($term) {
                $q->whereHas('item', function ($qi) use ($term) {
                    $qi->where('item_name', 'like', "%{$term}%")
                       ->orWhere('item_code', 'like', "%{$term}%");
                })->orWhereHas('department', function ($qd) use ($term) {
                    $qd->where('name', 'like', "%{$term}%");
                });
            });
        }

        $usedSub = StockUsage::query()
            ->selectRaw('COALESCE(SUM(quantity_used), 0)')
            ->whereColumn('stock_usages.department_stock_id', 'department_stocks.id');

        if ($periodType === 'monthly') {
            $d = Carbon::createFromFormat('Y-m', $periodValue);
            $usedSub->whereYear('stock_usages.created_at', $d->year)
                    ->whereMonth('stock_usages.created_at', $d->month);
        } elseif ($periodType === 'yearly') {
            $usedSub->whereYear('stock_usages.created_at', (int) $periodValue);
        } else {
            $usedSub->whereDate('stock_usages.created_at', $periodValue);
        }

        $query->select('department_stocks.*')
              ->addSelect(['used_stock' => $usedSub]);

        if ($request->filled('stock_status')) {
            switch ($request->stock_status) {
                case 'out':
                    $query->where('department_stocks.stock', '<=', 0);
                    break;
                case 'critical':
                    $query->whereBetween('department_stocks.stock', [1, 2]);
                    break;
                case 'low':
                    $query->whereBetween('department_stocks.stock', [1, 5]);
                    break;
                case 'available':
                    $query->where('department_stocks.stock', '>', 5);
                    break;
            }
        }

        $sort = $request->get('sort', 'updated_at');
        $dir  = $request->get('dir', 'desc') === 'asc' ? 'asc' : 'desc';

        switch ($sort) {
            case 'stock':
                $query->orderBy('department_stocks.stock', $dir);
                break;
            case 'used':
                $query->orderBy('used_stock', $dir);
                break;
            case 'item_name':
                $query->join('items', 'items.id', '=', 'department_stocks.item_id')
                      ->orderBy('items.item_name', $dir)
                      ->select('department_stocks.*')
                      ->addSelect(['used_stock' => $usedSub]);
                break;
            default:
                $query->orderBy('department_stocks.updated_at', $dir);
        }

        $stocks = $query->paginate(15)->appends($request->all());

        $stats = [
            'all'       => (clone $statsBase)->count(),
            'out'       => (clone $statsBase)->where('stock', '<=', 0)->count(),
            'critical'  => (clone $statsBase)->whereBetween('stock', [1, 2])->count(),
            'low'       => (clone $statsBase)->whereBetween('stock', [1, 5])->count(),
            'available' => (clone $statsBase)->where('stock', '>', 5)->count(),
        ];

        
        $categories = Category::all();
        $units      = Unit::all();


        $allocationDepartments = Department::where('is_active', true)
    ->where(function ($q) {
        $q->whereIn(DB::raw('UPPER(TRIM(code))'), ['OFC', 'EXP', 'DOM'])
          ->orWhereIn(DB::raw('UPPER(TRIM(report_group))'), ['OFFICE', 'EXIM', 'DOMESTIC']);
    })
    ->orderBy('name')
    ->get();

        return view('inventory.stock.index', compact(
            'stocks', 'departments', 'categories', 'units',
            'isPrivileged', 'stats', 'groupOptions', 'selectedGroup', 'qrDepartmentId'
        ));
    }

    public function destroy($id)
{
    if (!$this->isPrivileged()) {
        abort(403, 'Hanya Admin dan Super Admin yang dapat menghapus data stok.');
    }

    $stock = DepartmentStock::findOrFail($id);
    $itemName = $stock->item->item_name ?? 'item';
    $stock->delete();

    return back()->with('success', "Data stok '{$itemName}' berhasil dihapus.");
}
                

    /* ═══════════════════════════════════════════════════════════════
       GET ITEMS BY DEPARTMENT (AJAX)
    ═══════════════════════════════════════════════════════════════ */
    public function getItemsByDepartment(Request $request)
    {
        $departmentId = (int) $request->get('department_id');

        if (! $departmentId) {
            return response()->json([]);
        }

        $usableIds = $this->usableDepartmentIds();
        if ($usableIds !== null && ! in_array($departmentId, $usableIds, true)) {
            return response()->json([]);
        }

        $items = Item::whereHas('departmentStocks', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            })
            ->orderBy('item_name')
            ->get(['id', 'item_code', 'item_name']);

        return response()->json($items);
    }

    /* ═══════════════════════════════════════════════════════════════
       USAGE DETAIL
    ═══════════════════════════════════════════════════════════════ */
    public function usageDetail(Request $request, $id)
    {
        $stock = DepartmentStock::with(['department', 'item'])->findOrFail($id);

        $this->authorizeDepartment($stock);

        $periodType = $request->get('period_type', 'monthly');
        if (!in_array($periodType, ['daily', 'monthly', 'yearly', 'all'], true)) {
            $periodType = 'monthly';
        }

        $rawValue = (string) $request->get('period_value', now()->format('Y-m'));

        switch ($periodType) {
            case 'yearly':
                $periodValue = preg_match('/^\d{4}/', $rawValue) ? substr($rawValue, 0, 4) : now()->format('Y');
                break;
            case 'monthly':
                $periodValue = preg_match('/^\d{4}-\d{2}/', $rawValue) ? substr($rawValue, 0, 7) : now()->format('Y-m');
                break;
            case 'all':
                $periodValue = null;
                break;
            default:
                $periodValue = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawValue)
                    ? $rawValue
                    : now()->format('Y-m-d');
        }

        $query = StockUsage::with(['user', 'user.department'])
            ->where('department_stock_id', $stock->id);

        if ($periodType === 'monthly' && $periodValue) {
            $d = Carbon::createFromFormat('Y-m', $periodValue);
            $query->whereYear('created_at', $d->year)
                  ->whereMonth('created_at', $d->month);
        } elseif ($periodType === 'yearly' && $periodValue) {
            $query->whereYear('created_at', (int) $periodValue);
        } elseif ($periodType === 'daily' && $periodValue) {
            $query->whereDate('created_at', $periodValue);
        }

        $usages = $query->orderBy('created_at', 'desc')->paginate(20)->appends($request->all());

        $totalUsed        = (clone $query)->sum('quantity_used');
        $totalUsedAllTime = StockUsage::where('department_stock_id', $stock->id)->sum('quantity_used');

        $perUser = StockUsage::select('user_id', DB::raw('SUM(quantity_used) as total'))
            ->with('user', 'user.department')
            ->where('department_stock_id', $stock->id)
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->get();

        return view('inventory.stock.usage-detail', compact(
            'stock', 'usages', 'totalUsed', 'totalUsedAllTime',
            'perUser', 'periodType', 'periodValue'
        ));
    }

    public function updateAllocation(Request $request, $id)
{
    if (!$this->isPrivileged()) {
        abort(403, 'Hanya Admin dan Super Admin yang dapat mengubah alokasi stok.');
    }

    $request->validate([
        'department_id' => 'required|exists:departments,id',
        'stock'         => 'required|integer|min:0',
    ]);

    $sourceStock = DepartmentStock::findOrFail($id);
    $targetDept  = Department::findOrFail((int) $request->department_id);

    // Validasi ketat: hanya boleh Office (OFC), Exim (EXP), atau Domestic (DOM)
    $code  = strtoupper(trim((string) $targetDept->code));
    $group = strtoupper(trim((string) $targetDept->report_group));
    $isValid = in_array($code, ['OFC', 'EXP', 'DOM'], true)
        || in_array($group, ['OFFICE', 'EXIM', 'DOMESTIC'], true);

    if (!$isValid) {
        return back()->with('error', 'Tujuan alokasi hanya boleh ke Office, Exim / International, atau Domestic.');
    }

    DB::transaction(function () use ($sourceStock, $targetDept, $request) {
        $newStockQty = (int) $request->stock;

        // Jika departemen tidak berubah, cukup update jumlah stok
        if ((int) $sourceStock->department_id === (int) $targetDept->id) {
            $sourceStock->update(['stock' => $newStockQty]);
            return;
        }

        // Cek apakah barang yang sama sudah ada di departemen tujuan
        $existingTarget = DepartmentStock::where('department_id', $targetDept->id)
            ->where('item_id', $sourceStock->item_id)
            ->first();

        if ($existingTarget) {
            // Gabungkan stok ke record tujuan, lalu hapus record lama
            $existingTarget->stock += $newStockQty;
            $existingTarget->save();
            $sourceStock->delete();
        } else {
            // Pindahkan langsung ke departemen tujuan
            $sourceStock->update([
                'department_id' => $targetDept->id,
                'stock'         => $newStockQty,
            ]);
        }
    });

    return back()->with('success', "Alokasi barang berhasil diperbarui ke {$targetDept->name}.");
}


    /* ═══════════════════════════════════════════════════════════════
       IMPORT STEP 1 & 2
    ═══════════════════════════════════════════════════════════════ */
    public function importAnalyze(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
            'sheet'      => 'nullable|integer|min:0',
            'header_row' => 'nullable|integer|min:1',
        ]);

        try {
            [$sheetNames, $sheetIndex, $rows] = $this->loadSheet(
                $request->file('excel_file')->getRealPath(),
                (int) $request->input('sheet', 0)
            );
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Failed to read file: ' . $e->getMessage()], 422);
        }

        $rows = array_values($rows);
        if (count($rows) === 0) {
            return response()->json(['message' => 'This sheet is empty.'], 422);
        }

        $headerIdx = $request->filled('header_row')
            ? (int) $request->input('header_row') - 1
            : $this->detectHeaderRow($rows);
        $headerIdx = max(0, min($headerIdx, count($rows) - 1));

        $columns = [];
        $labels  = [];
        foreach ($rows[$headerIdx] as $i => $cell) {
            $label = $this->cleanText($cell);
            if ($label === '') {
                continue;
            }
            $labels[$i] = $label;
            $columns[]  = [
                'index'  => $i,
                'letter' => Coordinate::stringFromColumnIndex($i + 1),
                'label'  => $label,
            ];
        }

        $preview = [];
        foreach (array_slice($rows, $headerIdx + 1, 5) as $r) {
            $line = [];
            foreach ($labels as $i => $_) {
                $line[] = mb_strimwidth($this->cleanText($r[$i] ?? null), 0, 40, '…');
            }
            $preview[] = $line;
        }

        return response()->json([
            'sheets'        => $sheetNames,
            'sheet'         => $sheetIndex,
            'header_row'    => $headerIdx + 1,
            'columns'       => $columns,
            'suggested'     => (object) $this->suggestMapping($labels),
            'preview_heads' => array_values($labels),
            'preview'       => $preview,
            'total_rows'    => max(0, count($rows) - $headerIdx - 1),
        ]);
    }

    public function importProcess(Request $request)
    {
        $request->validate([
            'excel_file'          => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
            'sheet'               => 'nullable|integer|min:0',
            'header_row'          => 'required|integer|min:1',
            'mapping'             => 'required|array',
            'mapping.department'  => 'required|integer|min:0',
            'mapping.item_name'   => 'required|integer|min:0',
            'mapping.stock'       => 'required|integer|min:0',
            'mapping.item_code'   => 'nullable|integer|min:0',
            'default_category_id' => 'nullable|integer|exists:categories,id',
            'default_unit_id'     => 'nullable|integer|exists:units,id',
        ], [
            'excel_file.required'         => 'Excel file has not been selected.',
            'excel_file.mimes'            => 'File format must be .xlsx, .xls, or .csv.',
            'excel_file.max'              => 'Maximum file size is 5MB.',
            'excel_file.uploaded'         => 'Upload failed (possibly exceeding upload_max_filesize limit in PHP).',
            'mapping.department.required' => 'Department column has not been selected.',
            'mapping.item_name.required'  => 'Item Name column has not been selected.',
            'mapping.stock.required'      => 'Remaining Stock column has not been selected.',
        ]);

        try {
            [, , $rows] = $this->loadSheet(
                $request->file('excel_file')->getRealPath(),
                (int) $request->input('sheet', 0)
            );
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Failed to read Excel file: ' . $e->getMessage());
        }

        $map           = $request->input('mapping');
        $deptCol       = (int) $map['department'];
        $nameCol       = (int) $map['item_name'];
        $stockCol      = (int) $map['stock'];
        $codeCol       = (isset($map['item_code']) && $map['item_code'] !== '') ? (int) $map['item_code'] : null;
        $headerRow     = (int) $request->input('header_row');
        $manageableIds = $this->ownGroupDepartmentIds();

        $rows     = array_values($rows);
        $dataRows = array_slice($rows, $headerRow);

        $defaultCategoryId = $request->input('default_category_id');
        $defaultUnitId     = $request->input('default_unit_id');

        $needCategory = true;
        $needUnit     = true;

        $imported  = 0;
        $newItems  = 0;
        $newDepts  = 0;
        $filled    = 0;
        $skipped   = [];
        $deptCache = [];
        $lastDept  = null;

        $existingItems = Item::whereIn('item_code', array_filter(array_column($dataRows, $codeCol)))
            ->orWhereIn('item_name', array_filter(array_column($dataRows, $nameCol)))
            ->get()
            ->keyBy(function ($item) {
                return $item->item_code ?: $item->item_name;
            });

        foreach ($dataRows as $offset => $row) {
            $lineNum  = $headerRow + $offset + 1;
            $deptName = $this->cleanText($row[$deptCol] ?? null);
            $itemName = $this->cleanText($row[$nameCol] ?? null);
            $itemCode = $codeCol !== null ? $this->cleanText($row[$codeCol] ?? null) : '';
            $rawStock = $row[$stockCol] ?? null;

            if ($deptName === '' && $itemName === '' && $itemCode === ''
                && ($rawStock === null || trim((string) $rawStock) === '')) {
                continue;
            }

            if ($deptName === '') {
                if ($lastDept === null) {
                    $skipped[] = "Row {$lineNum}: department is empty";
                    continue;
                }
                $deptName = $lastDept;
                $filled++;
            } else {
                $lastDept = $deptName;
            }

            if ($itemName === '' && $itemCode === '') {
                $skipped[] = "Row {$lineNum}: item name and code are empty";
                continue;
            }

            $qty = $this->parseQty($rawStock);
            if ($qty === null) {
                $skipped[] = "Row {$lineNum}: invalid stock (\"" . $this->cleanText($rawStock) . "\")";
                continue;
            }
            if ($qty < 0) {
                $skipped[] = "Row {$lineNum}: negative stock ({$qty})";
                continue;
            }

            try {
                $department = $this->resolveDepartment($deptName, $deptCache, $newDepts, $manageableIds === null);

                if (! $department) {
                    $skipped[] = "Row {$lineNum}: department \"{$deptName}\" not found or unauthorized";
                    continue;
                }

                if ($manageableIds !== null && ! in_array((int) $department->id, $manageableIds, true)) {
                    $skipped[] = "Row {$lineNum}: unauthorized to import stock for \"{$department->name}\"";
                    continue;
                }

                $cacheKey = $itemCode ?: $itemName;
                $item = $existingItems->get($cacheKey);

                if (! $item && $itemName !== '') {
                    $item = $existingItems->get($itemName);
                }

                if (! $item) {
                    if ($itemCode === '') {
                        $itemCode = $this->generateAutoCode();
                    }

                    if ($needCategory && ! $defaultCategoryId) {
                        $skipped[] = "Row {$lineNum}: new item \"{$itemCode}\" requires a category, select \"Default Category\" in the import form";
                        continue;
                    }
                    if ($needUnit && ! $defaultUnitId) {
                        $skipped[] = "Row {$lineNum}: new item \"{$itemCode}\" requires a unit, select \"Default Unit\" in the import form";
                        continue;
                    }

                    $attrs = [
                        'item_code'     => $itemCode,
                        'item_name'     => $itemName !== '' ? $itemName : $itemCode,
                        'current_stock' => 0,
                        'minimum_stock' => 0,
                    ];
                    if ($needCategory) $attrs['category_id'] = $defaultCategoryId;
                    if ($needUnit)     $attrs['unit_id']     = $defaultUnitId;

                    $item = new Item();
                    $item->forceFill($attrs)->save();
                    $newItems++;

                    $existingItems->put($itemCode, $item);
                } elseif ($itemName !== '' && $item->item_name !== $itemName) {
                    $item->update(['item_name' => $itemName]);
                }

                $ds = DepartmentStock::where('item_id', $item->id)
                    ->where('department_id', $department->id)
                    ->first() ?? new DepartmentStock();

                $ds->item_id       = $item->id;
                $ds->department_id = $department->id;
                $ds->stock         = $qty;
                $ds->updated_at    = now();
                $ds->save();

                $imported++;
            } catch (\Throwable $e) {
                $skipped[] = "Row {$lineNum}: error - " . $e->getMessage();
            }
        }

        Log::info('Stock import completed', [
            'user_id'  => auth()->id(),
            'imported' => $imported,
            'skipped'  => count($skipped),
            'detail'   => $skipped,
        ]);

        $msg = "Successfully imported {$imported} stock records.";
        if ($newItems > 0) $msg .= " {$newItems} new items created.";
        if ($newDepts > 0) $msg .= " {$newDepts} new departments created.";
        if ($filled > 0)   $msg .= " {$filled} rows used the department from the row above.";

        $redirect = redirect()->back()->with('import_report', array_slice($skipped, 0, 30));

        if ($imported === 0) {
            return $redirect->with('warning', 'No data was imported. Check column mapping and reasons below.');
        }
        if (count($skipped) > 0) {
            $msg .= ' ' . count($skipped) . ' rows skipped.';
            return $redirect->with('warning', $msg);
        }

        return $redirect->with('success', $msg);
    }

    /* ═══════════════════════════════════════════════════════════════
       IMPORT HELPERS
    ═══════════════════════════════════════════════════════════════ */
    private function loadSheet(string $path, int $sheetIndex = 0): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $names = $spreadsheet->getSheetNames();
        if ($sheetIndex < 0 || $sheetIndex >= count($names)) {
            $sheetIndex = 0;
        }

        $rows = $spreadsheet->getSheet($sheetIndex)->toArray(null, true, false, false);
        $spreadsheet->disconnectWorksheets();

        return [$names, $sheetIndex, $rows];
    }

    private function detectHeaderRow(array $rows): int
    {
        $best      = 0;
        $bestScore = -1;

        foreach (array_slice($rows, 0, 20, true) as $i => $row) {
            $matches = 0;
            $strings = 0;
            foreach ($row as $cell) {
                if (!is_string($cell) || trim($cell) === '') {
                    continue;
                }
                $strings++;
                $norm = $this->normalize($cell);
                foreach (self::FIELD_ALIASES as $aliases) {
                    if ($this->scoreHeader($norm, $aliases) >= self::MIN_SCORE) {
                        $matches++;
                        break;
                    }
                }
            }
            $score = $matches * 10 + min($strings, 10);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best      = $i;
            }
        }

        return $best;
    }

    private function suggestMapping(array $labels): array
    {
        $candidates = [];
        foreach ($labels as $col => $label) {
            $norm = $this->normalize($label);
            if ($norm === '') {
                continue;
            }
            foreach (self::FIELD_ALIASES as $field => $aliases) {
                $score = $this->scoreHeader($norm, $aliases);
                if ($score >= self::MIN_SCORE) {
                    $candidates[] = [$score, $col, $field];
                }
            }
        }

        usort($candidates, fn ($a, $b) => $b[0] <=> $a[0]);

        $map  = [];
        $used = [];
        foreach ($candidates as [$score, $col, $field]) {
            if (isset($map[$field]) || isset($used[$col])) {
                continue;
            }
            $map[$field] = ['column' => $col, 'score' => $score];
            $used[$col]  = true;
        }

        return $map;
    }

    private function scoreHeader(string $norm, array $aliases): int
    {
        if ($norm === '') {
            return 0;
        }
        $best = 0;
        foreach ($aliases as $alias) {
            if ($norm === $alias) {
                return 100;
            }
            if (preg_match('/\b' . preg_quote($alias, '/') . '\b/u', $norm)) {
                $best = max($best, 60 + min(mb_strlen($alias), 20));
            }
            similar_text($norm, $alias, $pct);
            if ($pct >= 80) {
                $best = max($best, (int) ($pct * 0.85));
            }
        }
        return $best;
    }

    private function normalize(?string $v): string
    {
        $v = mb_strtolower((string) $v);
        $v = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $v);
        return trim(preg_replace('/\s+/', ' ', $v));
    }

    private function cleanText($v): string
    {
        if ($v === null || !is_scalar($v)) {
            return '';
        }
        return trim(preg_replace('/\s+/u', ' ', (string) $v));
    }

    private function parseQty($v): ?int
    {
        if ($v === null) {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (int) round($v);
        }
        $s = trim((string) $v);
        if ($s === '' || !preg_match('/-?\d+(?:[.,]\d+)*/', $s, $m)) {
            return null;
        }
        $num = $m[0];
        if (preg_match('/^-?\d{1,3}([.,]\d{3})+$/', $num)) {
            $num = str_replace(['.', ','], '', $num);
        } else {
            $num = str_replace(',', '.', $num);
        }
        return (int) round((float) $num);
    }

    private function generateAutoCode(): string
    {
        $last = Item::where('item_code', 'like', 'AUTO-%')
            ->orderByRaw('CAST(SUBSTRING(item_code, 6) AS UNSIGNED) DESC')
            ->value('item_code');

        $next = 1;
        if ($last && preg_match('/AUTO-(\d+)/', $last, $m)) {
            $next = (int) $m[1] + 1;
        }

        do {
            $code   = 'AUTO-' . str_pad($next, 3, '0', STR_PAD_LEFT);
            $exists = Item::where('item_code', $code)->exists();
            if ($exists) {
                $next++;
            }
        } while ($exists);

        return $code;
    }

    private function resolveDepartment(string $name, array &$cache, int &$created, bool $canCreate = false): ?Department
    {
        $key = mb_strtolower($name);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $dept = Department::whereRaw('LOWER(name) = ?', [$key])
            ->orWhereRaw('LOWER(code) = ?', [$key])
            ->first();

        if (! $dept) {
            if (! $canCreate) {
                return $cache[$key] = null;
            }

            $opsId = Department::whereRaw('UPPER(TRIM(code)) = ?', ['OPS'])->value('id');
            $code  = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));

            $dept = new Department();
            $dept->forceFill([
                'name'          => $name,
                'code'          => $code,
                'parent_id'     => $opsId,
                'report_group'  => $code,
                'type'          => 'division',
                'is_admin_only' => false,
                'cost_center'   => 'CC-' . str_pad(Department::count() + 1, 3, '0', STR_PAD_LEFT),
                'is_active'     => true,
            ])->save();
            $created++;
        }

        return $cache[$key] = $dept;
    }

    /* ═══════════════════════════════════════════════════════════════
       CREATE, STORE, USE
    ═══════════════════════════════════════════════════════════════ */
    public function create()
{
    $manageableIds = $this->ownGroupDepartmentIds();

    $departments = $manageableIds === null
        ? Department::whereIn('code', ['EXP', 'INT', 'DOM', 'OFC'])->orderBy('name')->get()
        : Department::whereIn('id', $manageableIds)->whereIn('code', ['EXP', 'INT', 'DOM', 'OFC'])->orderBy('name')->get();

    $categories = Category::orderBy('name')->get();
    $units      = Unit::orderBy('name')->get();

    return view('inventory.stock.create', compact('departments', 'categories', 'units'));
}

    public function store(Request $request)
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'item_id'       => 'required|exists:items,id',
            'stock'         => 'required|numeric|min:1',
            'note'          => 'nullable|string|max:255',
        ]);

        $manageableIds = $this->ownGroupDepartmentIds();
        if ($manageableIds !== null && ! in_array((int) $validated['department_id'], $manageableIds, true)) {
            abort(403, 'Unauthorized department.');
        }

        DB::transaction(function () use ($validated) {
            $departmentStock = DepartmentStock::firstOrCreate(
                [
                    'department_id' => $validated['department_id'],
                    'item_id'       => $validated['item_id'],
                ],
                ['stock' => 0]
            );

            $departmentStock->stock += $validated['stock'];
            $departmentStock->save();

            StockIn::create([
                'department_stock_id' => $departmentStock->id,
                'user_id'             => auth()->id(),
                'quantity_in'         => $validated['stock'],
                'note'                => $validated['note'] ?? null,
            ]);
        });

        return redirect()->route('inventory.stock.index')
            ->with('success', 'Incoming stock successfully recorded.');
    }

 public function printDepartmentQr($id)
    {
        $department = Department::findOrFail($id);
        $scanUrl    = url(\Illuminate\Support\Facades\URL::signedRoute('inventory.scan.dept', $department->id, null, false));

        return view('inventory.stock.print-qr', compact('department', 'scanUrl'));
    }

    public function scanDepartment($department_id)
    {
        $department = Department::findOrFail($department_id);

        $stocks = DepartmentStock::with(['item.unit'])
            ->where('department_id', $department->id)
            ->where('stock', '>', 0)
            ->get();

        $users = \App\Models\User::with('department')
            ->orderBy('name')
            ->get(['id', 'name', 'department_id']);

        $defaultDate = now()->format('Y-m-d');

        return view('inventory.stock.scan-department', compact('department', 'stocks', 'users', 'defaultDate'));
    }

    public function processScanDepartment(Request $request, $stock_id)
    {
        $validated = $request->validate([
            'user_id'       => 'required|exists:users,id',
            'quantity_used' => 'required|integer|min:1',
            'used_date'     => 'required|date|before_or_equal:today',
            'notes'         => 'required|string|max:255',
        ]);

        $usedAt = Carbon::parse($validated['used_date'])->setTimeFrom(now());
        $error  = null;
        $deptId = null;

        DB::transaction(function () use ($stock_id, $validated, $usedAt, &$error, &$deptId) {
            // Baris dikunci supaya dua HP tidak bisa mengambil stok yang sama bersamaan
            $stock  = DepartmentStock::lockForUpdate()->findOrFail($stock_id);
            $deptId = $stock->department_id;

            if ($stock->stock < $validated['quantity_used']) {
                $error = 'Stok tidak mencukupi. Sisa stok saat ini: ' . $stock->stock;
                return;
            }

            $stock->decrement('stock', $validated['quantity_used']);

            $data = [
                'department_stock_id' => $stock->id,
                'user_id'             => $validated['user_id'],
                'quantity_used'       => $validated['quantity_used'],
                'created_at'          => $usedAt,
                'updated_at'          => $usedAt,
            ];

            foreach (['purpose', 'note', 'notes'] as $column) {
                if (Schema::hasColumn('stock_usages', $column)) {
                    $data[$column] = $validated['notes'];
                    break;
                }
            }

            // forceFill agar tanggal pilihan tidak diabaikan oleh $fillable
            (new StockUsage())->forceFill($data)->save();
        });

        $url = \Illuminate\Support\Facades\URL::signedRoute('inventory.scan.dept', $deptId, null, false);

        return redirect()->to($url)->with(
            $error ? 'error' : 'success',
            $error ?? 'Pengambilan barang berhasil dicatat!'
        );
    }

    public function useItemForm($id)
    {
        $stock = DepartmentStock::with(['department', 'item'])->findOrFail($id);
        $this->authorizeDepartment($stock);
        return view('inventory.stock.use', compact('stock'));
    }

    public function processUseItem(Request $request, $id)
    {
        $validated = $request->validate([
            'used_stock' => 'required|integer|min:1',
        ]);

        $error = null;

        DB::transaction(function () use ($id, $validated, &$error) {
            $stock = DepartmentStock::lockForUpdate()->findOrFail($id);
            $this->authorizeDepartment($stock);

            if ($stock->stock < $validated['used_stock']) {
                $error = 'The usage quantity exceeds the available stock!';
                return;
            }

            $stock->stock -= $validated['used_stock'];
            $stock->save();

            StockUsage::create([
                'department_stock_id' => $stock->id,
                'user_id'             => auth()->id(),
                'quantity_used'       => $validated['used_stock'],
            ]);
        });

        if ($error) {
            return back()->with('error', $error);
        }

        return redirect()->route('inventory.stock.index')
            ->with('success', 'Stock successfully reduced and recorded in the system.');
    }

    /**
     * Validasi akses pemakaian/scan/detail stok:
     * User divisi diperbolehkan memakai barang divisinya sendiri maupun barang Office (OFC).
     */
    private function authorizeDepartment(DepartmentStock $stock): void
    {
        $usableIds = $this->usableDepartmentIds();

        if ($usableIds === null) {
            return;
        }

        if (! in_array((int) $stock->department_id, $usableIds, true)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /* ═══════════════════════════════════════════════════════════════
       EXPORT USAGE
    ═══════════════════════════════════════════════════════════════ */
    public function exportUsage(Request $request)
    {
        $request->validate([
            'start_date'    => 'nullable|date',
            'end_date'      => 'nullable|date|after_or_equal:start_date',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        $startDate = $request->input('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->input('end_date',   now()->format('Y-m-d'));

        $usableIds = $this->usableDepartmentIds();
        if ($usableIds === null) {
            $departmentId = $request->input('department_id');
        } else {
            $requestedDeptId = (int) $request->input('department_id');
            $departmentId = ($requestedDeptId && in_array($requestedDeptId, $usableIds, true))
                ? $requestedDeptId
                : auth()->user()->department_id;
        }

        $filename = 'stock-usage-' . $startDate . '_to_' . $endDate . '.xlsx';

        return Excel::download(
            new StockUsageExport($startDate, $endDate, $departmentId),
            $filename
        );
    }

    /* ═══════════════════════════════════════════════════════════════
       SCAN QR CODE (PENGGUNAAN BARANG VIA MOBILE)
    ═══════════════════════════════════════════════════════════════ */
    public function scanForm($id)
    {
        $stock = DepartmentStock::with(['department', 'item'])->findOrFail($id);

        // User dari divisi mana pun bisa scan barang divisinya sendiri maupun barang Office
        $this->authorizeDepartment($stock);

        return view('inventory.stock.scan-form', compact('stock'));
    }

    public function processScan(Request $request, $id)
    {
        $validated = $request->validate([
            'used_stock' => 'required|integer|min:1',
            'purpose'    => 'required|string|max:255',
        ]);

        $error = null;

        DB::transaction(function () use ($id, $validated, &$error) {
            $stock = DepartmentStock::lockForUpdate()->findOrFail($id);
            $this->authorizeDepartment($stock);

            if ($stock->stock < $validated['used_stock']) {
                $error = 'The usage quantity exceeds the available stock!';
                return;
            }

            $stock->stock -= $validated['used_stock'];
            $stock->save();

            $usageData = [
                'department_stock_id' => $stock->id,
                'user_id'             => auth()->id(),
                'quantity_used'       => $validated['used_stock'],
            ];

            if (Schema::hasColumn('stock_usages', 'purpose')) {
                $usageData['purpose'] = $validated['purpose'];
            } elseif (Schema::hasColumn('stock_usages', 'note')) {
                $usageData['note'] = $validated['purpose'];
            }

            StockUsage::create($usageData);
        });

        if ($error) {
            return back()->with('error', $error);
        }

        return redirect()->route('inventory.stock.index')
            ->with('success', 'Stock usage via QR scan successfully recorded.');
    }
}