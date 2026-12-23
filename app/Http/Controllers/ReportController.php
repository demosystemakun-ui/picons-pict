<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\DepartmentStock;
use App\Models\ManualConsumableSummary;
use App\Models\ProcurementRequest;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockUsage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        // Default filter: Bulan ini
        $startDate = $request->input('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate   = $request->input('end_date', now()->format('Y-m-d'));

        /* ═══════════════════════════════════════════════════════
           1. BARANG PALING SERING DIBELI (Berdasarkan PO)
        ═══════════════════════════════════════════════════════ */
        $topItems = PurchaseItem::query()
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->whereDate('purchases.order_date', '>=', $startDate)
            ->whereDate('purchases.order_date', '<=', $endDate)
            ->select(
                'purchase_items.product_name',
                DB::raw('SUM(purchase_items.qty_ordered) as total_qty'),
                DB::raw('SUM(purchase_items.qty_ordered * purchase_items.unit_price) as total_spent')
            )
            ->groupBy('purchase_items.product_name')
            ->orderByDesc('total_qty')
            ->take(10)
            ->get();

        /* ═══════════════════════════════════════════════════════
           2. VENDOR PALING AKTIF (Berdasarkan PO)
        ═══════════════════════════════════════════════════════ */
        $topVendors = Purchase::query()
            ->join('procurement_vendors', 'purchases.vendor_id', '=', 'procurement_vendors.id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereDate('purchases.order_date', '>=', $startDate)
            ->whereDate('purchases.order_date', '<=', $endDate)
            ->select(
                'procurement_vendors.vendor_name',
                DB::raw('COUNT(DISTINCT purchases.id) as total_po'),
                DB::raw('SUM(purchase_items.qty_ordered * purchase_items.unit_price) as total_spent')
            )
            ->groupBy('procurement_vendors.vendor_name')
            ->orderByDesc('total_spent')
            ->take(10)
            ->get();

        return view('reports.index', compact('topItems', 'topVendors', 'startDate', 'endDate'));
    }

    /**
     * Scope ketat: hanya PR yang berasal dari form Consumable Request
     * dan sudah lolos pemilihan vendor (winnerVendor).
     */
    private function consumableProcurementBaseQuery(): Builder
    {
        return ProcurementRequest::query()
            ->whereHas('winnerVendor')
            ->where(function (Builder $q) {
                $q->where('source', 'consumable')
                    ->orWhereHas('items', function (Builder $itemQ) {
                        $itemQ->whereNotNull('consumable_request_item_id');
                    });
            });
    }

    public function consumableSummary(Request $request)
    {
        $division  = trim((string) $request->query('division', ''));
        $pic       = trim((string) $request->query('pic', ''));
        $status    = trim((string) $request->query('status', ''));
        $startDate = trim((string) $request->query('start_date', ''));
        $endDate   = trim((string) $request->query('end_date', ''));

        $relations = ['items', 'winnerVendor', 'finalComparison'];
        if (method_exists(ProcurementRequest::class, 'purchase')) {
            $relations[] = 'purchase';
        } elseif (method_exists(ProcurementRequest::class, 'purchases')) {
            $relations[] = 'purchases';
        }

        $procurements = $this->consumableProcurementBaseQuery()
            ->with($relations)
            ->when($division !== '', fn (Builder $q) => $q->where('division', $division))
            ->when($pic !== '', function (Builder $q) use ($pic) {
                $q->where(function (Builder $w) use ($pic) {
                    $w->where('request_by', 'like', "%{$pic}%")
                      ->orWhere('prepared_by', 'like', "%{$pic}%");
                });
            })
            ->when($startDate !== '', fn (Builder $q) => $q->whereDate('created_at', '>=', $startDate))
            ->when($endDate !== '', fn (Builder $q) => $q->whereDate('created_at', '<=', $endDate))
            ->orderByDesc('created_at')
            ->get();

        $purchaseTable   = (new Purchase())->getTable();
        $hasReceivedDate = Schema::hasColumn($purchaseTable, 'received_date');
        $hasReceivedAt   = Schema::hasColumn($purchaseTable, 'received_at');
        $hasDeliveryDate = Schema::hasColumn($purchaseTable, 'delivery_date');

        $systemGroups = $procurements->map(function ($pr) use ($hasReceivedDate, $hasReceivedAt, $hasDeliveryDate) {
            $purchase = $pr->purchase
                ?? (isset($pr->purchases) ? $pr->purchases->sortByDesc('id')->first() : null);

            $orderDateRaw = $purchase?->order_date
                ?? $purchase?->created_at
                ?? $pr->finalComparison?->request_date
                ?? $pr->created_at;

            $deliveryDateRaw = null;
            if ($purchase) {
                if ($hasReceivedDate && !empty($purchase->received_date)) {
                    $deliveryDateRaw = $purchase->received_date;
                } elseif ($hasReceivedAt && !empty($purchase->received_at)) {
                    $deliveryDateRaw = $purchase->received_at;
                } elseif ($hasDeliveryDate && !empty($purchase->delivery_date)) {
                    $deliveryDateRaw = $purchase->delivery_date;
                } elseif ($purchase->status === 'completed') {
                    $deliveryDateRaw = $purchase->updated_at;
                }
            }

            $days = ($orderDateRaw && $deliveryDateRaw)
                ? Carbon::parse($orderDateRaw)->startOfDay()->diffInDays(Carbon::parse($deliveryDateRaw)->startOfDay())
                : null;

            $isDelivered = !is_null($deliveryDateRaw);

            $items = $pr->items->map(function ($item) {
                return (object) [
                    'item_name' => $item->item_name ?? '-',
                    'qty'       => (int) round((float) ($item->quantity ?? 0)),
                    'unit'      => $item->unit ?? '',
                ];
            });

            if ($items->isEmpty()) {
                $items = collect([(object) [
                    'item_name' => $pr->description ?? '-',
                    'qty'       => 1,
                    'unit'      => 'Unit',
                ]]);
            }

            return (object) [
                'is_manual'        => false,
                'manual_id'        => null,
                'sort_date'        => optional($pr->created_at)->timestamp ?? 0,
                'sort_created'     => optional($pr->created_at)->timestamp ?? 0,
                'pr_no'            => $pr->finalComparison?->final_number ?: $pr->no,
                'pr_awal_no'       => $pr->no,
                'pr_date'          => optional($pr->created_at)->format('d-M-y') ?? '-',
                'division'         => $pr->division ?: '-',
                'pic'              => $pr->request_by ?: ($pr->prepared_by ?: '-'),
                'vendor_name'      => $pr->winnerVendor?->vendor_name ?: '-',
                'procurement_date' => optional($pr->created_at)->format('d-M-y') ?? '-',
                'order_date'       => $orderDateRaw ? Carbon::parse($orderDateRaw)->format('d-M-y') : '-',
                'delivery_date'    => $deliveryDateRaw ? Carbon::parse($deliveryDateRaw)->format('d-M-y') : 'Pending',
                'lead_time_days'   => $days,
                'is_delivered'     => $isDelivered,
                'items'            => $items,
            ];
        });

        // Ambil & gabungkan data input manual
        $manualGroups = collect();
        if (Schema::hasTable('manual_consumable_summaries')) {
            $manuals = ManualConsumableSummary::with('items')
                ->when($division !== '', fn (Builder $q) => $q->where('division', $division))
                ->when($pic !== '', fn (Builder $q) => $q->where('pic', 'like', "%{$pic}%"))
                ->when($startDate !== '', fn (Builder $q) => $q->whereDate('pr_date', '>=', $startDate))
                ->when($endDate !== '', fn (Builder $q) => $q->whereDate('pr_date', '<=', $endDate))
                ->orderByDesc('pr_date')
                ->orderByDesc('created_at')
                ->get();

            $manualGroups = $manuals->map(function ($m) {
                $isDelivered = !is_null($m->delivery_date);
                $days = ($m->order_date && $m->delivery_date)
                    ? $m->order_date->startOfDay()->diffInDays($m->delivery_date->startOfDay())
                    : null;

                $items = $m->items->map(fn ($item) => (object) [
                    'id'        => $item->id,
                    'item_name' => $item->item_name,
                    'qty'       => (int) round((float) $item->qty),
                    'unit'      => $item->unit,
                ]);

                return (object) [
                    'is_manual'            => true,
                    'manual_id'            => $m->id,
                    'sort_date'            => optional($m->pr_date)->timestamp ?? 0,
                    'sort_created'         => optional($m->created_at)->timestamp ?? 0,
                    'pr_no'                => $m->pr_no,
                    'pr_awal_no'           => $m->pr_no,
                    'pr_date'              => optional($m->pr_date)->format('d-M-y') ?? '-',
                    'pr_date_raw'          => optional($m->pr_date)->format('Y-m-d') ?? '',
                    'division'             => $m->division,
                    'pic'                  => $m->pic,
                    'vendor_name'          => $m->vendor_name ?: '-',
                    'vendor_name_raw'      => $m->vendor_name ?: '',
                    'procurement_date'     => optional($m->procurement_date)->format('d-M-y') ?? '-',
                    'procurement_date_raw' => optional($m->procurement_date)->format('Y-m-d') ?? '',
                    'order_date'           => optional($m->order_date)->format('d-M-y') ?? '-',
                    'order_date_raw'       => optional($m->order_date)->format('Y-m-d') ?? '',
                    'delivery_date'        => $isDelivered ? $m->delivery_date->format('d-M-y') : 'Pending',
                    'delivery_date_raw'    => $isDelivered ? $m->delivery_date->format('Y-m-d') : '',
                    'lead_time_days'       => $days,
                    'is_delivered'         => $isDelivered,
                    'items'                => $items,
                ];
            });
        }

        // Gabung dan urutkan: tanggal terbaru di atas, lalu waktu input terbaru di atas
        $groups = $systemGroups->concat($manualGroups)
            ->sort(function ($a, $b) {
                return [$b->sort_date, $b->sort_created] <=> [$a->sort_date, $a->sort_created];
            })
            ->values();

        if ($status === 'delivered') {
            $groups = $groups->where('is_delivered', true)->values();
        } elseif ($status === 'pending') {
            $groups = $groups->where('is_delivered', false)->values();
        }

        $systemDivisions = $this->consumableProcurementBaseQuery()
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->distinct()
            ->pluck('division');

        $manualDivisions = Schema::hasTable('manual_consumable_summaries')
            ? ManualConsumableSummary::whereNotNull('division')->where('division', '!=', '')->distinct()->pluck('division')
            : collect();

        $divisions = $systemDivisions->concat($manualDivisions)->unique()->sort()->values();

        $deliveredGroups = $groups->where('is_delivered', true);
        $avgLeadTime = $deliveredGroups->count() > 0
            ? round($deliveredGroups->avg('lead_time_days'), 1)
            : null;

        return view('reports.consumable-summary', [
            'groups'       => $groups,
            'divisions'    => $divisions,
            'division'     => $division,
            'pic'          => $pic,
            'status'       => $status,
            'startDate'    => $startDate,
            'endDate'      => $endDate,
            'totalGroups'  => $groups->count(),
            'totalItems'   => $groups->sum(fn ($g) => $g->items->count()),
            'pendingCount' => $groups->where('is_delivered', false)->count(),
            'avgLeadTime'  => $avgLeadTime,
        ]);
    }

    public function storeManualConsumableSummary(Request $request)
    {
        $validated = $request->validate([
            'pr_no'             => 'required|string|max:120',
            'pr_date'           => 'required|date',
            'division'          => 'required|string|max:80',
            'pic'               => 'required|string|max:120',
            'vendor_name'       => 'nullable|string|max:150',
            'procurement_date'  => 'required|date',
            'order_date'        => 'required|date',
            'delivery_date'     => 'nullable|date',
            'items'             => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.qty'       => 'required|numeric|min:0.01',
            'items.*.unit'      => 'required|string|max:50',
        ]);

        DB::transaction(function () use ($validated) {
            $summary = ManualConsumableSummary::create([
                'pr_no'            => $validated['pr_no'],
                'pr_date'          => $validated['pr_date'],
                'division'         => $validated['division'],
                'pic'              => $validated['pic'],
                'vendor_name'      => $validated['vendor_name'] ?? null,
                'procurement_date' => $validated['procurement_date'],
                'order_date'       => $validated['order_date'],
                'delivery_date'    => $validated['delivery_date'] ?? null,
                'created_by'       => auth()->id(),
            ]);

            foreach ($validated['items'] as $item) {
                $summary->items()->create([
                    'item_name' => $item['item_name'],
                    'qty'       => (int) round((float) $item['qty']),
                    'unit'      => $item['unit'],
                ]);
            }
        });

        return redirect()->route('reports.consumable-summary')
            ->with('success', 'Data manual berhasil ditambahkan ke rekap.');
    }

    public function updateManualConsumableSummary(Request $request, ManualConsumableSummary $manual)
    {
        $validated = $request->validate([
            'pr_no'             => 'required|string|max:120',
            'pr_date'           => 'required|date',
            'division'          => 'required|string|max:80',
            'pic'               => 'required|string|max:120',
            'vendor_name'       => 'nullable|string|max:150',
            'procurement_date'  => 'required|date',
            'order_date'        => 'required|date',
            'delivery_date'     => 'nullable|date',
            'items'             => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.qty'       => 'required|numeric|min:0.01',
            'items.*.unit'      => 'required|string|max:50',
        ]);

        DB::transaction(function () use ($validated, $manual) {
            $manual->update([
                'pr_no'            => $validated['pr_no'],
                'pr_date'          => $validated['pr_date'],
                'division'         => $validated['division'],
                'pic'              => $validated['pic'],
                'vendor_name'      => $validated['vendor_name'] ?? null,
                'procurement_date' => $validated['procurement_date'],
                'order_date'       => $validated['order_date'],
                'delivery_date'    => $validated['delivery_date'] ?? null,
            ]);

            // Replace items dengan daftar terbaru dari form edit
            $manual->items()->delete();

            foreach ($validated['items'] as $item) {
                $manual->items()->create([
                    'item_name' => $item['item_name'],
                    'qty'       => (int) round((float) $item['qty']),
                    'unit'      => $item['unit'],
                ]);
            }
        });

        return redirect()->route('reports.consumable-summary')
            ->with('success', 'Data manual berhasil diperbarui.');
    }

    public function destroyManualConsumableSummary(ManualConsumableSummary $manual)
    {
        $manual->delete();

        return redirect()->route('reports.consumable-summary')
            ->with('success', 'Data manual berhasil dihapus.');
    }

    /**
     * Pengelompokan divisi menjadi 3 grup utama: EXIM, DOMESTIC, dan OFFICE.
     */
    private function resolveDivisionGroups(): array
    {
        $departments = Department::where('is_active', true)->get();

        $opsParentIds = $departments->filter(fn ($d) =>
            $d->type === 'parent' || strtoupper(trim((string) $d->code)) === 'OPS'
        )->pluck('id')->map(fn ($id) => (int) $id)->all();

        $domesticIds = $departments->filter(fn ($d) =>
            strtoupper(trim((string) $d->code)) === 'DOM'
            || strtoupper(trim((string) $d->report_group)) === 'DOMESTIC'
        )->pluck('id')->map(fn ($id) => (int) $id)->all();

        $officeIds = $departments->filter(fn ($d) =>
            strtoupper(trim((string) $d->code)) === 'OFC'
            || strtoupper(trim((string) $d->report_group)) === 'OFFICE'
            || $d->type === 'admin'
            || (bool) $d->is_admin_only
        )->pluck('id')->map(fn ($id) => (int) $id)->all();

        $eximIds = $departments->filter(function ($d) use ($opsParentIds, $domesticIds, $officeIds) {
            $id = (int) $d->id;
            return ! in_array($id, $opsParentIds, true)
                && ! in_array($id, $domesticIds, true)
                && ! in_array($id, $officeIds, true);
        })->pluck('id')->map(fn ($id) => (int) $id)->all();

        return [
            'exim'     => ['label' => 'EXIM',     'ids' => $eximIds],
            'domestic' => ['label' => 'DOMESTIC', 'ids' => $domesticIds],
            'office'   => ['label' => 'OFFICE',   'ids' => $officeIds],
        ];
    }

   public function outgoingConsumable(Request $request)
{
    $month      = (int) $request->input('month', now()->month);
    $year       = (int) $request->input('year', now()->year);
    $pic        = trim((string) $request->input('pic', ''));
    $department = trim((string) $request->input('department', ''));

    $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
    $endOfMonth   = (clone $startOfMonth)->endOfMonth()->endOfDay();

    $usages = StockUsage::with(['departmentStock.item.unit', 'departmentStock.department', 'user'])
        ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
        ->when($department !== '', function (Builder $q) use ($department) {
            $q->whereHas('departmentStock.department', fn (Builder $d) => $d->where('id', $department));
        })
        ->when($pic !== '', function (Builder $q) use ($pic) {
            $q->where(function (Builder $w) use ($pic) {
                if (Schema::hasColumn('stock_usages', 'pic_name')) {
                    $w->where('pic_name', 'like', "%{$pic}%");
                }
                $w->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$pic}%"));
            });
        })
        ->orderBy('created_at', 'asc')
        ->get();

    $departments = Department::where('is_active', true)->orderBy('name')->get();

    // Kelompokkan berdasarkan Tanggal (Y-m-d) + Nama PIC (case-insensitive)
    $grouped = $usages->groupBy(function ($usage) {
        $dateKey = optional($usage->created_at)->format('Y-m-d') ?? 'unknown';
        $picName = trim((string) ($usage->pic_name ?? $usage->user?->name ?? '-'));
        return $dateKey . '|' . strtolower($picName);
    });

    $groups = $grouped->values()->map(function ($groupUsages, $index) {
        $first = $groupUsages->first();
        $last  = $groupUsages->last();

        $items = $groupUsages->map(function ($usage) {
            $stock = $usage->departmentStock;
            $item  = $stock?->item;
            $unit  = $item?->unit?->name ?? ($item?->unit?->code ?? 'Pcs');

            $purposeText = $usage->purpose
                ?? $usage->notes
                ?? $item?->item_name
                ?? '-';

            if (!empty($item?->item_name) && !empty($usage->purpose) && stripos($usage->purpose, $item->item_name) === false) {
                $purposeText = "{$item->item_name} ({$usage->purpose})";
            }

            return (object) [
                'purpose' => $purposeText,
                'qty'     => rtrim(rtrim(number_format((float) $usage->quantity_used, 2, '.', ''), '0'), '.') . ' ' . $unit,
            ];
        })->values();

        return (object) [
            'no'          => $index + 1,
            'date'        => optional($first->created_at)->format('d M Y') ?? '-',
            'pic'         => $first->pic_name ?? $first->user?->name ?? '-',
            'verified_by' => $last->user?->name ?? 'System',
            'verified_at' => optional($last->created_at)->format('d/m/y H:i') ?? '-',
            'items'       => $items,
        ];
    });

    return view('reports.outgoing-consumable', [
        'groups'      => $groups,
        'departments' => $departments,
        'month'       => $month,
        'year'        => $year,
        'monthTitle'  => strtoupper($startOfMonth->format('F Y')),
        'pic'         => $pic,
        'department'  => $department,
        'formCode'    => 'FMR-150-' . $startOfMonth->format('y'),
    ]);
}


    /**
     * Laporan Inventory Stock Consumable per bulan & divisi (Exim, Domestic, Office).
     */
    public function inventoryStock(Request $request)
    {
        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year', now()->year);

        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth   = (clone $startOfMonth)->endOfMonth()->endOfDay();

        $divisionMap = $this->resolveDivisionGroups();

        $selectedDivisions = $request->has('filter_applied')
            ? array_values(array_intersect(array_keys($divisionMap), (array) $request->input('divisions', [])))
            : ['exim', 'domestic', 'office'];

        $hasStockInTable = class_exists(\App\Models\StockIn::class) && Schema::hasTable('stock_ins');
        $hasStockUsage   = class_exists(StockUsage::class) && Schema::hasTable('stock_usages');

        $sections = [];

        foreach ($selectedDivisions as $divKey) {
            $meta    = $divisionMap[$divKey];
            $deptIds = $meta['ids'];

            if (empty($deptIds)) {
                continue;
            }

            $groupedStocks = DepartmentStock::with(['item.unit'])
                ->whereIn('department_id', $deptIds)
                ->get()
                ->filter(fn ($ds) => $ds->item !== null)
                ->sortBy(fn ($ds) => strtolower($ds->item->item_name))
                ->groupBy('item_id');

            $rows = [];
            $no   = 1;

            foreach ($groupedStocks as $itemId => $stocks) {
                $firstStock   = $stocks->first();
                $item         = $firstStock->item;
                $stockIds     = $stocks->pluck('id')->all();
                $currentStock = (float) $stocks->sum('stock');

                $stockOut   = 0.0;
                $usageAfter = 0.0;

                if ($hasStockUsage) {
                    $stockOut = (float) StockUsage::whereIn('department_stock_id', $stockIds)
                        ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                        ->sum('quantity_used');

                    $usageAfter = (float) StockUsage::whereIn('department_stock_id', $stockIds)
                        ->where('created_at', '>', $endOfMonth)
                        ->sum('quantity_used');
                }

                $stockInMonth = 0.0;
                $inAfter      = 0.0;
                $arrivalDate  = null;

                if ($hasStockInTable) {
                    $stockInMonth = (float) \App\Models\StockIn::whereIn('department_stock_id', $stockIds)
                        ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                        ->sum('quantity_in');

                    $inAfter = (float) \App\Models\StockIn::whereIn('department_stock_id', $stockIds)
                        ->where('created_at', '>', $endOfMonth)
                        ->sum('quantity_in');

                    $arrivalDate = \App\Models\StockIn::whereIn('department_stock_id', $stockIds)
                        ->where('created_at', '<=', $endOfMonth)
                        ->latest('created_at')
                        ->value('created_at');
                }

                if (! $arrivalDate) {
                    $arrivalDate = $firstStock->updated_at ?? $firstStock->created_at;
                }

                $remaining = max(0, $currentStock + $usageAfter - $inAfter);
                $stockIn   = $stockInMonth > 0 ? $stockInMonth : ($remaining + $stockOut);

                $unitLabel = $item->unit->name ?? ($item->unit->code ?? 'Pcs');
                $minStock  = (float) ($item->minimum_stock ?? 1);
                $remark    = ($remaining <= 0 || $remaining <= $minStock) ? 'Will be order' : '';

                $rows[] = [
                    'no'           => $no++,
                    'item_name'    => $item->item_name,
                    'arrival_date' => $arrivalDate ? Carbon::parse($arrivalDate)->format('d F Y') : '-',
                    'stock_in'     => $stockIn,
                    'stock_out'    => $stockOut,
                    'remaining'    => $remaining,
                    'unit'         => $unitLabel,
                    'remark'       => $remark,
                ];
            }

            $sections[] = [
                'key'   => $divKey,
                'label' => $meta['label'],
                'rows'  => $rows,
            ];
        }

        $signDate   = $request->input('sign_date', now()->format('Y-m-d'));
        $preparedBy = $request->input('prepared_by', auth()->user()->name ?? 'Elsa');
        $checkedBy  = $request->input('checked_by', 'Dwi Widy Handoko');
        $approvedBy = $request->input('approved_by', 'Takumi Nibe');

        return view('reports.inventory-stock', [
            'month'             => $month,
            'year'              => $year,
            'monthTitle'        => strtoupper($startOfMonth->format('F')) . " '" . $startOfMonth->format('y'),
            'monthCellLabel'    => strtoupper($startOfMonth->format('F')),
            'selectedDivisions' => $selectedDivisions,
            'sections'          => $sections,
            'signDate'          => $signDate,
            'signDateFormatted' => Carbon::parse($signDate)->format('d F Y'),
            'preparedBy'        => $preparedBy,
            'checkedBy'         => $checkedBy,
            'approvedBy'        => $approvedBy,
        ]);
    }
}
