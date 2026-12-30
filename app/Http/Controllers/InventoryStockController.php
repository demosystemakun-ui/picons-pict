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
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    /* ═══════════════════════════════════════════════════════════════
       HAK AKSES & GRUP DIVISI
    ═══════════════════════════════════════════════════════════════ */

    /** Super Admin & Admin dapat mengakses seluruh divisi. */
    private function isPrivileged(): bool
    {
        $user = auth()->user();

        return $user && $user->hasAnyRole(['Super Admin', 'Admin']);
    }

    /** Pengelompokan divisi aktif ke grup Exim, Domestic, dan Office. */
    private function resolveDivisionGroups(): array
    {
        $departments = Department::where('is_active', true)->get();

        $idsFor = fn (string $code, string $group) => $departments
            ->filter(fn ($d) => strtoupper(trim((string) $d->code)) === $code
                || strtoupper(trim((string) $d->report_group)) === $group)
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return [
            'exim'     => $idsFor('EXP', 'EXIM'),
            'domestic' => $idsFor('DOM', 'DOMESTIC'),
            'office'   => $idsFor('OFC', 'OFFICE'),
        ];
    }

    private function groupKeyFromCode(string $code): ?string
    {
        foreach (self::GROUP_CODES as $key => $codes) {
            if (in_array(strtoupper(trim($code)), $codes, true)) {
                return $key;
            }
        }

        return null;
    }

    /** Department milik grup user sendiri (input/import). Null = Super Admin / Admin. */
    private function ownGroupDepartmentIds(): ?array
    {
        if ($this->isPrivileged()) {
            return null;
        }

        $userDeptId = (int) (auth()->user()?->department_id ?? 0);
        $groups     = $this->resolveDivisionGroups();

        if (in_array($userDeptId, $groups['domestic'], true)) {
            return $groups['domestic'];
        }

        if (in_array($userDeptId, $groups['office'], true)) {
            return $groups['office'];
        }

        return $groups['exim'];
    }

    /** Department yang boleh dilihat & dipakai: grup sendiri + Office. Null = semua. */
    private function usableDepartmentIds(): ?array
    {
        if ($this->isPrivileged()) {
            return null;
        }

        $ownIds = $this->ownGroupDepartmentIds() ?? [];
        $groups = $this->resolveDivisionGroups();

        return array_values(array_unique(array_merge($ownIds, $groups['office'])));
    }

    private function authorizeDepartment(DepartmentStock $stock): void
    {
        $usableIds = $this->usableDepartmentIds();

        if ($usableIds !== null && ! in_array((int) $stock->department_id, $usableIds, true)) {
            abort(403, 'Unauthorized action.');
        }
    }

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
        // Daftar stok hanya milik departemen sendiri. Office tetap bisa DIPAKAI (lihat usableDepartmentIds),
        // tapi tidak ikut tampil di inventory Admin Departemen.
        $usableIds    = $isPrivileged ? null : array_values(array_unique(array_merge(
            $this->ownGroupDepartmentIds() ?? [],
            array_filter([(int) auth()->user()->department_id])
        )));
        $groups       = $this->resolveDivisionGroups();

        $periodType = $request->get('period_type', 'all');
        if (! in_array($periodType, ['all', 'daily', 'monthly', 'yearly'], true)) {
            $periodType = 'all';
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

        $departments = Department::where('is_active', true)
            ->whereIn('code', ['EXP', 'INT', 'DOM', 'OFC'])
            ->when(! $isPrivileged, fn ($q) => $q->whereIn('id', $usableIds))
            ->orderBy('name')
            ->get();

        if (! $isPrivileged) {
            $query->whereIn('department_id', $usableIds);
            $statsBase->whereIn('department_id', $usableIds);
        }

        if ($filteredIds !== null) {
            $query->whereIn('department_id', $filteredIds);
            $statsBase->whereIn('department_id', $filteredIds);
        }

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

        /* Departemen untuk tombol "Cetak QR Lemari" */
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

        // Admin Departemen tidak punya filter departemen, jadi tombol QR selalu untuk departemennya sendiri
        if (! $isPrivileged) {
            $qrDepartmentId = (int) auth()->user()->department_id ?: null;
        }

        if ($request->filled('search')) {
            // LOWER() di kedua sisi supaya kapital tidak berpengaruh
            $like = '%' . mb_strtolower(trim($request->search)) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereHas('item', function ($qi) use ($like) {
                    $qi->where(function ($w) use ($like) {
                        $w->whereRaw('LOWER(item_name) LIKE ?', [$like])
                          ->orWhereRaw('LOWER(item_code) LIKE ?', [$like]);
                    });
                })->orWhereHas('department', function ($qd) use ($like) {
                    $qd->whereRaw('LOWER(name) LIKE ?', [$like]);
                });
            });
        }

        $usedSub = StockUsage::query()
            ->selectRaw('COALESCE(SUM(quantity_used), 0)')
            ->whereColumn('stock_usages.department_stock_id', 'department_stocks.id');

        // Total barang masuk per baris stok
        $inTable = (new StockIn())->getTable();
        $inSub   = StockIn::query()
            ->selectRaw('COALESCE(SUM(quantity_in), 0)')
            ->whereColumn("{$inTable}.department_stock_id", 'department_stocks.id');

        if ($periodType === 'monthly') {
            $d = Carbon::createFromFormat('!Y-m', $periodValue);
            $usedSub->whereYear('stock_usages.created_at', $d->year)
                    ->whereMonth('stock_usages.created_at', $d->month);
            $inSub->whereYear("{$inTable}.created_at", $d->year)
                  ->whereMonth("{$inTable}.created_at", $d->month);
        } elseif ($periodType === 'yearly') {
            $usedSub->whereYear('stock_usages.created_at', (int) $periodValue);
            $inSub->whereYear("{$inTable}.created_at", (int) $periodValue);
        } elseif ($periodType === 'daily') {
            $usedSub->whereDate('stock_usages.created_at', $periodValue);
            $inSub->whereDate("{$inTable}.created_at", $periodValue);
        }

        $query->select('department_stocks.*')
              ->addSelect(['used_stock' => $usedSub, 'in_stock' => $inSub]);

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
                      ->orderBy('items.item_name', $dir);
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

        $categories = Category::orderBy('name')->get();
        $units      = Unit::orderBy('name')->get();

        $allocationDepartments = Department::where('is_active', true)
            ->where(function ($q) {
                $q->whereIn(DB::raw('UPPER(TRIM(code))'), ['OFC', 'EXP', 'DOM'])
                  ->orWhereIn(DB::raw('UPPER(TRIM(report_group))'), ['OFFICE', 'EXIM', 'DOMESTIC']);
            })
            ->orderBy('name')
            ->get();

        return view('inventory.stock.index', compact(
            'stocks', 'departments', 'categories', 'units', 'isPrivileged',
            'stats', 'groupOptions', 'selectedGroup', 'qrDepartmentId', 'allocationDepartments'
        ));
    }

    /* ═══════════════════════════════════════════════════════════════
       ITEM, BARANG MASUK, EDIT, HAPUS
    ═══════════════════════════════════════════════════════════════ */
    public function quickStoreItem(Request $request)
    {
        $validated = $request->validate([
            'item_code'   => 'required|string|max:50|unique:items,item_code',
            'item_name'   => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'unit_id'     => 'required|exists:units,id',
            'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:2048',
            'image_url'   => 'nullable|string|max:500',
        ], [
            'item_code.unique'     => 'This item code is already in use.',
            'item_code.required'   => 'Item code is required.',
            'item_name.required'   => 'Item name is required.',
            'category_id.required' => 'Please select a category.',
            'unit_id.required'     => 'Please select a unit.',
        ]);

        $item = new Item();
        $item->forceFill([
            'item_code'     => trim($validated['item_code']),
            'item_name'     => trim($validated['item_name']),
            'category_id'   => (int) $validated['category_id'],
            'unit_id'       => (int) $validated['unit_id'],
            'minimum_stock' => 0,
            'current_stock' => 0,
            'image'         => $this->storeItemImageToR2($request->file('image'), $request->input('image_url')),
            'status'        => 'active',
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'New item added.',
            'id'      => $item->id,
            'item'    => $item->load('unit'),
        ]);
    }

    /** Simpan gambar barang ke bucket R2. Mengembalikan path, URL asli, atau gambar lama. */
    protected function storeItemImageToR2(?UploadedFile $file, ?string $imageUrl, ?string $oldPath = null): ?string
    {
        $prefix = 'attachments/consumable-items';

        $save = function (string $ext, string $contents) use ($prefix): string {
            $path = $prefix . '/' . now()->format('YmdHis') . '-' . Str::random(8) . '.' . $ext;

            if (! Storage::disk('r2')->put($path, $contents)) {
                throw ValidationException::withMessages(['image' => 'Image upload failed. Please try again.']);
            }

            return $path;
        };

        // 1. Upload file / paste / drag & drop
        if ($file && $file->isValid()) {
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');

            return $save($ext === 'jpeg' ? 'jpg' : $ext, file_get_contents($file->getRealPath()));
        }

        // 2. URL gambar
        $url = trim((string) $imageUrl);
        if ($url === '') {
            return $oldPath;
        }

        if (str_contains($url, $prefix . '/')) {
            $after = Str::after($url, $prefix . '/');

            return $prefix . '/' . ltrim(parse_url($after, PHP_URL_PATH) ?? $after, '/');
        }

        if (! preg_match('/^https?:\/\//i', $url)) {
            return $oldPath;
        }

        // Server hanya boleh mengunduh dari alamat publik, bukan localhost / jaringan internal
        $ip = gethostbyname((string) parse_url($url, PHP_URL_HOST));

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            try {
                $response = Http::timeout(10)->withoutRedirecting()->get($url);
                $type     = strtolower((string) $response->header('Content-Type'));
                $ext      = match (true) {
                    str_starts_with($type, 'image/jpeg') => 'jpg',
                    str_starts_with($type, 'image/png')  => 'png',
                    str_starts_with($type, 'image/webp') => 'webp',
                    str_starts_with($type, 'image/gif')  => 'gif',
                    default                              => null,
                };

                if ($response->ok() && $ext) {
                    return $save($ext, $response->body());
                }
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                Log::warning('Item image download failed', ['url' => $url, 'error' => $e->getMessage()]);
            }
        }

        return $url;
    }

    /** Barang masuk dari tombol "+ In" di tabel stok. */
    public function storeIn(Request $request, $id)
    {
        abort_unless($this->isPrivileged(), 403);

        $data = $request->validate([
            'quantity'      => 'required|integer|min:1',
            'received_date' => 'required|date|before_or_equal:today',
            'note'          => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($id, $data) {
            $stock = DepartmentStock::lockForUpdate()->findOrFail($id);
            $stock->increment('stock', $data['quantity']);

            $date = Carbon::parse($data['received_date'])->setTimeFrom(now());

            (new StockIn())->forceFill([
                'department_stock_id' => $stock->id,
                'user_id'             => auth()->id(),
                'quantity_in'         => $data['quantity'],
                'note'                => $data['note'] ?? null,
                'created_at'          => $date,
                'updated_at'          => $date,
            ])->save();
        });

        return back()->with('success', 'Incoming stock added.');
    }

    public function updateAllocation(Request $request, $id)
    {
        if (! $this->isPrivileged()) {
            abort(403, 'Only Admin and Super Admin can edit stock data.');
        }

        $source = DepartmentStock::with('item')->findOrFail($id);

        $data = $request->validate([
            'item_name'     => 'required|string|max:255',
            'item_code'     => 'required|string|max:50|unique:items,item_code,' . $source->item_id,
            'category_id'   => 'required|exists:categories,id',
            'unit_id'       => 'required|exists:units,id',
            'department_id' => 'required|exists:departments,id',
            'stock'         => 'required|integer|min:0',
            'image'         => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:2048',
            'image_url'     => 'nullable|string|max:500',
        ], [
            'item_code.unique' => 'This item code is already in use.',
        ]);

        $target = Department::findOrFail((int) $data['department_id']);
        $moved  = (int) $source->department_id !== (int) $target->id;

        $allowed = in_array(strtoupper(trim((string) $target->code)), ['OFC', 'EXP', 'DOM'], true)
            || in_array(strtoupper(trim((string) $target->report_group)), ['OFFICE', 'EXIM', 'DOMESTIC'], true);

        if ($moved && ! $allowed) {
            return back()->with('error', 'Stock can only be allocated to Office, Exim / International, or Domestic.');
        }

        $image = $this->storeItemImageToR2(
            $request->file('image'),
            $request->input('image_url'),
            $source->item->image
        );

        DB::transaction(function () use ($source, $target, $moved, $data, $image) {
            $source->item->forceFill([
                'item_name'   => $data['item_name'],
                'item_code'   => $data['item_code'],
                'category_id' => $data['category_id'],
                'unit_id'     => $data['unit_id'],
                'image'       => $image,
            ])->save();

            $qty      = (int) $data['stock'];
            $existing = $moved
                ? DepartmentStock::where('department_id', $target->id)
                    ->where('item_id', $source->item_id)
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($existing) {
                // Riwayat dipindah dulu sebelum baris lama dihapus
                $existing->stock += $qty;
                $existing->save();
                StockUsage::where('department_stock_id', $source->id)->update(['department_stock_id' => $existing->id]);
                StockIn::where('department_stock_id', $source->id)->update(['department_stock_id' => $existing->id]);
                $source->delete();
                return;
            }

            $source->department_id = $target->id;
            $source->stock         = $qty;
            $source->save();
        });

        return back()->with('success', "'{$data['item_name']}' updated.");
    }

    public function destroy($id)
    {
        if (! $this->isPrivileged()) {
            abort(403, 'Only Admin and Super Admin can delete stock data.');
        }

        $stock = DepartmentStock::with('item')->findOrFail($id);

        $itemName = $stock->item->item_name ?? 'item';

        // Riwayat pemakaian & stok masuk ikut dihapus permanen
        DB::transaction(function () use ($stock) {
            StockUsage::where('department_stock_id', $stock->id)->delete();
            StockIn::where('department_stock_id', $stock->id)->delete();
            $stock->delete();
        });

        Log::info('Stock deleted', [
            'user_id'       => auth()->id(),
            'item_id'       => $stock->item_id,
            'department_id' => $stock->department_id,
            'stock'         => $stock->stock,
        ]);

        return back()->with('success', "Stock '{$itemName}' deleted.");
    }

    public function getItemsByDepartment(Request $request)
    {
        $departmentId = (int) $request->get('department_id');
        $usableIds    = $this->usableDepartmentIds();

        if (! $departmentId || ($usableIds !== null && ! in_array($departmentId, $usableIds, true))) {
            return response()->json([]);
        }

        $items = Item::query()
            ->where('status', 'active')
            ->when(! $request->boolean('all_active'), fn ($q) => $q->whereHas(
                'departmentStocks',
                fn ($d) => $d->where('department_id', $departmentId)
            ))
            ->orderBy('item_name')
            ->get(['id', 'item_code', 'item_name', 'image']);

        return response()->json($items);
    }

    /* ═══════════════════════════════════════════════════════════════
       USAGE DETAIL
    ═══════════════════════════════════════════════════════════════ */
    public function usageDetail(Request $request, $id)
    {
        $stock = DepartmentStock::with(['department', 'item'])->findOrFail($id);
        $this->authorizeDepartment($stock);

        $periodType = $request->get('period_type', 'all');
        if (! in_array($periodType, ['daily', 'monthly', 'yearly', 'all'], true)) {
            $periodType = 'all';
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
                $periodValue = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawValue) ? $rawValue : now()->format('Y-m-d');
        }

        $query = StockUsage::with(['user', 'user.department'])
            ->where('department_stock_id', $stock->id);

        if ($periodType === 'monthly') {
            $d = Carbon::createFromFormat('!Y-m', $periodValue);
            $query->whereYear('created_at', $d->year)->whereMonth('created_at', $d->month);
        } elseif ($periodType === 'yearly') {
            $query->whereYear('created_at', (int) $periodValue);
        } elseif ($periodType === 'daily') {
            $query->whereDate('created_at', $periodValue);
        }

        $totalUsed = (clone $query)->sum('quantity_used');
        $usages    = $query->orderBy('created_at', 'desc')->paginate(20)->appends($request->all());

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

        $dataRows = array_slice(array_values($rows), $headerRow);

        $defaultCategoryId = $request->input('default_category_id');
        $defaultUnitId     = $request->input('default_unit_id');

        $imported  = 0;
        $newItems  = 0;
        $newDepts  = 0;
        $filled    = 0;
        $skipped   = [];
        $deptCache = [];
        $lastDept  = null;

        $codes = $codeCol !== null ? array_filter(array_column($dataRows, $codeCol)) : [];

        $existingItems = Item::whereIn('item_code', $codes)
            ->orWhereIn('item_name', array_filter(array_column($dataRows, $nameCol)))
            ->get()
            ->keyBy(fn ($item) => $item->item_code ?: $item->item_name);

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

                $item = $existingItems->get($itemCode ?: $itemName);

                if (! $item && $itemName !== '') {
                    $item = $existingItems->get($itemName);
                }

                if (! $item) {
                    if ($itemCode === '') {
                        $itemCode = $this->generateAutoCode();
                    }
                    if (! $defaultCategoryId) {
                        $skipped[] = "Row {$lineNum}: new item \"{$itemCode}\" requires a category, select \"Default Category\" in the import form";
                        continue;
                    }
                    if (! $defaultUnitId) {
                        $skipped[] = "Row {$lineNum}: new item \"{$itemCode}\" requires a unit, select \"Default Unit\" in the import form";
                        continue;
                    }

                    $item = new Item();
                    $item->forceFill([
                        'item_code'     => $itemCode,
                        'item_name'     => $itemName !== '' ? $itemName : $itemCode,
                        'category_id'   => $defaultCategoryId,
                        'unit_id'       => $defaultUnitId,
                        'current_stock' => 0,
                        'minimum_stock' => 0,
                    ])->save();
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
            return $redirect->with('warning', $msg . ' ' . count($skipped) . ' rows skipped.');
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
                if (! is_string($cell) || trim($cell) === '') {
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
        if ($v === null || ! is_scalar($v)) {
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
        if ($s === '' || ! preg_match('/-?\d+(?:[.,]\d+)*/', $s, $m)) {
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
       TAMBAH STOK
    ═══════════════════════════════════════════════════════════════ */
    public function create()
    {
        $manageableIds = $this->ownGroupDepartmentIds();

        $departments = Department::whereIn('code', ['EXP', 'INT', 'DOM', 'OFC'])
            ->when($manageableIds !== null, fn ($q) => $q->whereIn('id', $manageableIds))
            ->orderBy('name')
            ->get();

        $categories = Category::orderBy('name')->get();
        $units      = Unit::orderBy('name')->get();

        return view('inventory.stock.create', compact('departments', 'categories', 'units'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'item_id'       => 'required|exists:items,id',
            'stock'         => 'required|integer|min:1',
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

    /* ═══════════════════════════════════════════════════════════════
       PEMAKAIAN STOK
    ═══════════════════════════════════════════════════════════════ */

    /** Kurangi stok dan catat riwayat. Mengembalikan pesan error, atau null jika berhasil. */
    private function takeStock($stockId, int $qty, int $userId, ?string $purpose = null, ?Carbon $usedAt = null, bool $checkAccess = true): ?string
    {
        return DB::transaction(function () use ($stockId, $qty, $userId, $purpose, $usedAt, $checkAccess) {
            $stock = DepartmentStock::lockForUpdate()->findOrFail($stockId);

            if ($checkAccess) {
                $this->authorizeDepartment($stock);
            }

            if ($stock->stock < $qty) {
                return 'Not enough stock. Current stock: ' . $stock->stock;
            }

            $stock->stock -= $qty;
            $stock->save();

            $data = [
                'department_stock_id' => $stock->id,
                'user_id'             => $userId,
                'quantity_used'       => $qty,
                'created_at'          => $usedAt ?? now(),
                'updated_at'          => $usedAt ?? now(),
            ];

            foreach (['purpose', 'note', 'notes'] as $column) {
                if ($purpose !== null && Schema::hasColumn('stock_usages', $column)) {
                    $data[$column] = $purpose;
                    break;
                }
            }

            (new StockUsage())->forceFill($data)->save();

            return null;
        });
    }

    public function useItemForm($id)
    {
        $stock = DepartmentStock::with(['department', 'item'])->findOrFail($id);
        $this->authorizeDepartment($stock);

        return view('inventory.stock.use', compact('stock'));
    }

    public function processUseItem(Request $request, $id)
    {
        $validated = $request->validate(['used_stock' => 'required|integer|min:1']);

        $error = $this->takeStock($id, (int) $validated['used_stock'], (int) auth()->id());

        if ($error) {
            return back()->with('error', $error);
        }

        return redirect()->route('inventory.stock.index')
            ->with('success', 'Stock successfully reduced and recorded in the system.');
    }

    public function scanForm($id)
    {
        $stock = DepartmentStock::with(['department', 'item'])->findOrFail($id);
        $this->authorizeDepartment($stock);

        return view('inventory.stock.scan-form', compact('stock'));
    }

    public function processScan(Request $request, $id)
    {
        $validated = $request->validate([
            'used_stock' => 'required|integer|min:1',
            'purpose'    => 'required|string|max:255',
        ]);

        $error = $this->takeStock($id, (int) $validated['used_stock'], (int) auth()->id(), $validated['purpose']);

        if ($error) {
            return back()->with('error', $error);
        }

        return redirect()->route('inventory.stock.index')
            ->with('success', 'Stock usage via QR scan successfully recorded.');
    }

    /* ═══════════════════════════════════════════════════════════════
       QR LEMARI (TANPA LOGIN)
    ═══════════════════════════════════════════════════════════════ */
    public function printDepartmentQr($id)
    {
        $department = Department::findOrFail($id);
        $scanUrl    = route('inventory.scan.dept', $department->id);

        return view('inventory.stock.print-qr', compact('department', 'scanUrl'));
    }

    /** Department yang orangnya boleh mengambil dari lemari ini. Null = semua (lemari Office). */
    private function cabinetUserDepartmentIds(Department $department): ?array
    {
        $groups = $this->resolveDivisionGroups();
        $key    = $this->groupKeyFromCode((string) $department->code);

        foreach ($groups as $groupKey => $ids) {
            if (in_array((int) $department->id, $ids, true)) {
                $key = $groupKey;
                break;
            }
        }

        if ($key === 'office') {
            return null;
        }

        $ids = [(int) $department->id];

        if ($key !== null) {
            $codeIds = Department::whereIn(DB::raw('UPPER(TRIM(code))'), self::GROUP_CODES[$key])->pluck('id')->all();
            $ids     = array_merge($ids, $groups[$key], array_map('intval', $codeIds));
        }

        return array_values(array_unique($ids));
    }

    public function scanDepartment($department_id)
    {
        $department = Department::findOrFail($department_id);

        $stocks = DepartmentStock::with(['item.unit'])
            ->where('department_id', $department->id)
            ->where('stock', '>', 0)
            ->get()
            ->sortBy(fn ($stock) => $stock->item->item_name ?? '', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $userDeptIds = $this->cabinetUserDepartmentIds($department);

        $users = User::with('department')
            ->when($userDeptIds !== null, fn ($q) => $q->whereIn('department_id', $userDeptIds))
            ->orderBy('name')
            ->get(['id', 'name', 'department_id']);

        $defaultDate = now()->format('Y-m-d');

        return view('inventory.stock.scan-department', compact('department', 'stocks', 'users', 'defaultDate'));
    }

    public function processScanDepartment(Request $request, $department_id)
    {
        $department = Department::findOrFail($department_id);

        $validated = $request->validate([
            'items'     => 'required|array|min:1|max:50',
            'items.*'   => 'required|integer|min:1',
            'user_id'   => 'required|exists:users,id',
            'used_date' => 'required|date|before_or_equal:today',
            'notes'     => 'required|string|max:255',
        ], [
            'items.required' => 'Add at least one item to your request.',
        ]);

        // Dicek juga di server, bukan cuma disembunyikan di dropdown
        $userDeptIds = $this->cabinetUserDepartmentIds($department);

        if ($userDeptIds !== null
            && ! User::whereKey($validated['user_id'])->whereIn('department_id', $userDeptIds)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => 'This person is not allowed to take items from this cabinet.',
            ]);
        }

        $items = $validated['items'];
        ksort($items); // urutan lock konsisten, mencegah deadlock

        $usedAt = Carbon::parse($validated['used_date'])->setTimeFrom(now());

        // Semua barang berhasil, atau tidak ada stok yang terpotong sama sekali
        DB::transaction(function () use ($items, $validated, $department, $usedAt) {
            foreach ($items as $stockId => $qty) {
                $stock = DepartmentStock::with('item')
                    ->where('department_id', $department->id)
                    ->find($stockId);

                if (! $stock) {
                    throw ValidationException::withMessages([
                        'items' => 'One of the items is no longer available in this cabinet.',
                    ]);
                }

                $error = $this->takeStock(
                    $stock->id,
                    (int) $qty,
                    (int) $validated['user_id'],
                    $validated['notes'],
                    $usedAt,
                    false // halaman ini memang terbuka tanpa login
                );

                if ($error) {
                    throw ValidationException::withMessages([
                        'items' => ($stock->item->item_name ?? 'Item') . ': ' . $error,
                    ]);
                }
            }
        });

        return redirect()->route('inventory.scan.dept', $department->id)
            ->with('success', 'Request recorded: ' . count($items) . ' item(s) taken.');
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
        $endDate   = $request->input('end_date', now()->format('Y-m-d'));

        $usableIds = $this->usableDepartmentIds();
        if ($usableIds === null) {
            $departmentId = $request->input('department_id');
        } else {
            $requestedDeptId = (int) $request->input('department_id');
            $departmentId = ($requestedDeptId && in_array($requestedDeptId, $usableIds, true))
                ? $requestedDeptId
                : auth()->user()->department_id;
        }

        return Excel::download(
            new StockUsageExport($startDate, $endDate, $departmentId),
            "stock-usage-{$startDate}_to_{$endDate}.xlsx"
        );
    }
}

// adbahdbhd