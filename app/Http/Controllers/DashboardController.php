<?php

namespace App\Http\Controllers;

use App\Models\CashAdvance;
use App\Models\ConsumableRequest;
use App\Models\Department;
use App\Models\DepartmentStock;
use App\Models\Item;
use App\Models\Liquidation;
use App\Models\ProcurementRequest;
use App\Models\ProcurementRequestItem;
use App\Models\Purchase;
use App\Models\Reimbursement;
use App\Models\StockUsage;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    private function resolveDivisionGroups(): array
    {
        $departments = Department::where('is_active', true)->get();

        $opsParentIds = $departments->filter(function ($d) {
            return $d->type === 'parent'
                || strtoupper(trim((string) $d->code)) === 'OPS';
        })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $domesticIds = $departments->filter(function ($d) {
            return strtoupper(trim((string) $d->code)) === 'DOM'
                || strtoupper(trim((string) $d->report_group)) === 'DOMESTIC';
        })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $officeIds = $departments->filter(function ($d) {
            return strtoupper(trim((string) $d->code)) === 'OFC'
                || strtoupper(trim((string) $d->report_group)) === 'OFFICE'
                || $d->type === 'admin'
                || (bool) $d->is_admin_only;
        })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $eximIds = $departments->filter(function ($d) use ($opsParentIds, $domesticIds, $officeIds) {
            $id = (int) $d->id;
            return ! in_array($id, $opsParentIds, true)
                && ! in_array($id, $domesticIds, true)
                && ! in_array($id, $officeIds, true);
        })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $operationsIds = array_values(array_unique(array_merge(
            $domesticIds,
            $eximIds,
            $opsParentIds
        )));

        return [
            'operations' => $operationsIds,
            'domestic'   => $domesticIds,
            'exim'       => $eximIds,
            'office'     => $officeIds,
        ];
    }

    private function summarizeStockByDeptIds(array $ids): object
    {
        if (empty($ids)) {
            return (object) [
                'total_items'     => 0,
                'total_stock'     => 0,
                'low_stock_count' => 0,
            ];
        }

        // Logika low stock mengikuti items.minimum_stock (tanpa fallback wajib 5):
        //   minimum_stock > 0  -> low jika stock <= minimum_stock + buffer (20%, min 2)
        //   minimum_stock <= 0 -> low hanya jika stock <= 0 (habis)
        $agg = DepartmentStock::query()
            ->join('items', 'items.id', '=', 'department_stocks.item_id')
            ->whereIn('department_stocks.department_id', $ids)
            ->selectRaw('
                COUNT(DISTINCT department_stocks.item_id) as total_items,
                COALESCE(SUM(department_stocks.stock), 0) as total_stock,
                SUM(CASE
                    WHEN COALESCE(items.minimum_stock, 0) > 0
                         AND department_stocks.stock <= items.minimum_stock + GREATEST(2, CEIL(items.minimum_stock * 0.2))
                    THEN 1
                    WHEN COALESCE(items.minimum_stock, 0) <= 0
                         AND department_stocks.stock <= 0
                    THEN 1
                    ELSE 0
                END) as low_stock_count
            ')
            ->first();

        return (object) [
            'total_items'     => (int) ($agg->total_items ?? 0),
            'total_stock'     => (int) ($agg->total_stock ?? 0),
            'low_stock_count' => (int) ($agg->low_stock_count ?? 0),
        ];
    }

    public function index()
    {
        $user    = auth()->user();
        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin', 'Admin Departemen']);

        /* ═══════════════════════════════════════════════════════
           USER BIASA (STAFF)
        ═══════════════════════════════════════════════════════ */
        if (! $isAdmin) {
            $myPRs = ProcurementRequest::where('user_id', $user->id);

            $my_pr_total    = (clone $myPRs)->count();
            $my_pr_pending  = (clone $myPRs)->where('status', 'pending')->count();
            $my_pr_approved = (clone $myPRs)->whereIn('status', [
                'approved', 'processed', 'pending_review_final',
                'pending_final_sign', 'final_approved', 'received', 'completed',
            ])->count();
            $my_pr_rejected = (clone $myPRs)->whereIn('status', ['rejected', 'revision'])->count();

            $recent_prs = (clone $myPRs)->latest()->take(5)->get();

            $most_used_items = ProcurementRequestItem::whereHas('procurementRequest', function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                })
                ->select('item_name', DB::raw('SUM(quantity) as total_used'))
                ->groupBy('item_name')
                ->orderByDesc('total_used')
                ->take(5)
                ->get();

            return view('dashboard.user', compact(
                'my_pr_total', 'my_pr_pending', 'my_pr_approved', 'my_pr_rejected',
                'recent_prs', 'most_used_items'
            ));
        }

        /* ═══════════════════════════════════════════════════════
           ADMIN & ADMIN DEPARTEMEN
        ═══════════════════════════════════════════════════════ */
        $divisionGroups  = $this->resolveDivisionGroups();
        $canViewAllDepts = $user->hasAnyRole(['Super Admin', 'Admin']);
        $isDeptAdmin     = $user->hasRole('Admin Departemen') && ! $canViewAllDepts;
        $allowedDeptIds  = [];

        if ($isDeptAdmin) {
            $userDeptId = (int) $user->department_id;

            if (in_array($userDeptId, $divisionGroups['domestic'], true)) {
                $allowedDeptIds = $divisionGroups['domestic'];
            } elseif (in_array($userDeptId, $divisionGroups['office'], true)) {
                $allowedDeptIds = $divisionGroups['office'];
            } else {
                $allowedDeptIds = $divisionGroups['exim'];
            }
        }

        $scopeByDivision = function ($query) use ($isDeptAdmin, $allowedDeptIds) {
            if (! $isDeptAdmin) {
                return $query;
            }

            if (empty($allowedDeptIds)) {
                return $query->whereRaw('1 = 0');
            }

            $model = $query->getModel();
            $table = $model->getTable();

            if (Schema::hasColumn($table, 'department_id')) {
                return $query->whereIn($table . '.department_id', $allowedDeptIds);
            }

            if (method_exists($model, 'user')) {
                return $query->whereHas('user', fn ($q) => $q->whereIn('department_id', $allowedDeptIds));
            }

            if (method_exists($model, 'procurementRequest')) {
                return $query->whereHas('procurementRequest', fn ($q) => $q->whereIn('department_id', $allowedDeptIds));
            }

            return $query;
        };

        /* ── BASE QUERY PER MODUL ── */
        $deptStockQuery     = $scopeByDivision(DepartmentStock::query());
        $procurementQuery   = $scopeByDivision(ProcurementRequest::query());
        $consumableQuery    = $scopeByDivision(ConsumableRequest::query());
        $cashAdvanceQuery   = $scopeByDivision(CashAdvance::query());
        $liquidationQuery   = $scopeByDivision(Liquidation::query());
        $reimbursementQuery = $scopeByDivision(Reimbursement::query());
        $purchaseQuery      = $scopeByDivision(Purchase::query());

        /* ── STOCK & ITEM METRICS ── */
        $totalItem = $isDeptAdmin
            ? (clone $deptStockQuery)->distinct('item_id')->count('item_id')
            : Item::count();

        $totalStock = (clone $deptStockQuery)->sum('stock') ?? 0;

        /* ── REPORT OPERATIONS (DOMESTIC & EXIM) + OFFICE ── */
        $divisionReport = null;
        if ($canViewAllDepts) {
            $opsStats    = $this->summarizeStockByDeptIds($divisionGroups['operations']);
            $domStats    = $this->summarizeStockByDeptIds($divisionGroups['domestic']);
            $eximStats   = $this->summarizeStockByDeptIds($divisionGroups['exim']);
            $officeStats = $this->summarizeStockByDeptIds($divisionGroups['office']);

            $grandTotal = $opsStats->total_stock + $officeStats->total_stock;

            $divisionReport = (object) [
                'grand_total_stock' => $grandTotal,
                'operations'        => (object) [
                    'code'            => 'OPS',
                    'name'            => 'Operations',
                    'subtitle'        => 'Domestic & Exim Operations',
                    'total_stock'     => $opsStats->total_stock,
                    'total_items'     => $opsStats->total_items,
                    'low_stock_count' => $opsStats->low_stock_count,
                    'share_pct'       => $grandTotal > 0 ? round(($opsStats->total_stock / $grandTotal) * 100, 1) : 0,
                    'domestic'        => (object) [
                        'code'            => 'DOM',
                        'name'            => 'Domestic',
                        'subtitle'        => 'Domestic Division',
                        'total_stock'     => $domStats->total_stock,
                        'total_items'     => $domStats->total_items,
                        'low_stock_count' => $domStats->low_stock_count,
                    ],
                    'exim'            => (object) [
                        'code'            => 'EXP',
                        'name'            => 'Exim',
                        'subtitle'        => 'Exim Division',
                        'total_stock'     => $eximStats->total_stock,
                        'total_items'     => $eximStats->total_items,
                        'low_stock_count' => $eximStats->low_stock_count,
                    ],
                ],
                'office'            => (object) [
                    'code'            => 'OFC',
                    'name'            => 'Office',
                    'subtitle'        => 'Office & Administration',
                    'total_stock'     => $officeStats->total_stock,
                    'total_items'     => $officeStats->total_items,
                    'low_stock_count' => $officeStats->low_stock_count,
                    'share_pct'       => $grandTotal > 0 ? round(($officeStats->total_stock / $grandTotal) * 100, 1) : 0,
                ],
            ];
        }

        // Logika low stock / will be order mengikuti items.minimum_stock:
        //   minimum_stock > 0  -> stock <= minimum_stock + buffer (20%, min 2)
        //   minimum_stock <= 0 -> hanya stock <= 0 (habis)
        $lowStockDeptStocks = (clone $deptStockQuery)
            ->with(['item.category', 'item.unit', 'department'])
            ->where(function ($q) {
                $q->whereHas('item', function ($itemQ) {
                    $itemQ->where('items.minimum_stock', '>', 0)
                          ->whereRaw('department_stocks.stock <= items.minimum_stock + GREATEST(2, CEIL(items.minimum_stock * 0.2))');
                })->orWhere(function ($q2) {
                    $q2->whereHas('item', function ($itemQ) {
                        $itemQ->where(function ($minQ) {
                            $minQ->whereNull('items.minimum_stock')
                                 ->orWhere('items.minimum_stock', '<=', 0);
                        });
                    })->where('department_stocks.stock', '<=', 0);
                });
            })
            ->get();

        $lowStockItems = $lowStockDeptStocks->map(function ($deptStock) use ($divisionGroups) {
            $item = $deptStock->item;
            if ($item) {
                $deptId     = (int) $deptStock->department_id;
                $groupLabel = in_array($deptId, $divisionGroups['domestic'], true)
                    ? 'Domestic'
                    : (in_array($deptId, $divisionGroups['office'], true) ? 'Office' : 'Exim');

                $item->current_stock = $deptStock->stock;
                $item->item_name     = $item->item_name . ' (' . $groupLabel . ')';
            }
            return $item;
        })->filter();

        $lowStockCount = $lowStockDeptStocks->count();
        $totalVendor   = Vendor::where('is_active', true)->count();

        /* ── PENDING REQUEST & APPROVAL ── */
        $pendingProcurement   = (clone $procurementQuery)->where('status', 'pending')->count();
        $pendingConsumable    = (clone $consumableQuery)->where('status', 'pending')->count();
        $pendingCashAdvance   = (clone $cashAdvanceQuery)->where('status', 'pending')->count();
        $pendingLiquidation   = (clone $liquidationQuery)->where('status', 'pending')->count();
        $pendingReimbursement = (clone $reimbursementQuery)->where('status', 'pending')->count();

        $pendingReq = $pendingProcurement + $pendingConsumable + $pendingCashAdvance + $pendingLiquidation + $pendingReimbursement;
        $pendingApp = (clone $procurementQuery)->where('status', 'approved')->count()
                    + (clone $consumableQuery)->where('status', 'approved')->count();

        /* ── GOODS RECEIVED ── */
        $goodsReceivedCount = (clone $procurementQuery)->where(function ($q) {
            $q->whereIn('status', ['received', 'completed']);

            foreach (['delivery_date', 'received_date', 'received_at', 'delivered_at'] as $col) {
                if (Schema::hasColumn('procurement_requests', $col)) {
                    $q->orWhereNotNull($col);
                }
            }

            if (method_exists(ProcurementRequest::class, 'purchase')) {
                $q->orWhereHas('purchase', function ($pq) {
                    $pq->whereIn('status', ['received', 'completed', 'delivered']);
                    foreach (['delivery_date', 'received_date', 'received_at', 'delivered_at'] as $col) {
                        if (Schema::hasColumn('purchases', $col)) {
                            $pq->orWhereNotNull($col);
                        }
                    }
                });
            }
        })->count();

        if ($goodsReceivedCount === 0) {
            $goodsReceivedCount = (clone $purchaseQuery)->where(function ($q) {
                $q->whereIn('status', ['received', 'completed', 'delivered']);

                foreach (['delivery_date', 'received_date', 'received_at', 'delivered_at'] as $col) {
                    if (Schema::hasColumn('purchases', $col)) {
                        $q->orWhereNotNull($col);
                    }
                }
            })->count();
        }

        /* ── STATS UTAMA ── */
        $stats = [
            'total_item'       => $totalItem,
            'total_stock'      => $totalStock,
            'low_stock'        => $lowStockCount,
            'pending_request'  => $pendingReq,
            'pending_approval' => $pendingApp,
            'purchase_order'   => (clone $purchaseQuery)->count(),
            'goods_received'   => $goodsReceivedCount,
        ];

        /* ── BREAKDOWN PER MODUL ── */
        $moduleTotals = [
            'procurement_total'      => (clone $procurementQuery)->count(),
            'procurement_pending'    => $pendingProcurement,
            'procurement_approved'   => (clone $procurementQuery)->where('status', 'approved')->count(),
            'procurement_rejected'   => (clone $procurementQuery)->where('status', 'rejected')->count(),

            'consumable_total'       => (clone $consumableQuery)->count(),
            'consumable_pending'     => $pendingConsumable,
            'consumable_approved'    => (clone $consumableQuery)->where('status', 'approved')->count(),
            'consumable_rejected'    => (clone $consumableQuery)->where('status', 'rejected')->count(),

            'cash_advance_total'     => (clone $cashAdvanceQuery)->count(),
            'cash_advance_pending'   => $pendingCashAdvance,
            'cash_advance_approved'  => (clone $cashAdvanceQuery)->where('status', 'approved')->count(),
            'cash_advance_rejected'  => (clone $cashAdvanceQuery)->where('status', 'rejected')->count(),

            'liquidation_total'      => (clone $liquidationQuery)->count(),
            'liquidation_pending'    => $pendingLiquidation,
            'liquidation_approved'   => (clone $liquidationQuery)->where('status', 'approved')->count(),
            'liquidation_rejected'   => (clone $liquidationQuery)->where('status', 'rejected')->count(),

            'reimbursement_total'    => (clone $reimbursementQuery)->count(),
            'reimbursement_pending'  => $pendingReimbursement,
            'reimbursement_approved' => (clone $reimbursementQuery)->where('status', 'approved')->count(),
            'reimbursement_rejected' => (clone $reimbursementQuery)->where('status', 'rejected')->count(),
        ];

        /* ── GRAFIK ITEM USAGE ── */
        $usageChartData = StockUsage::with('departmentStock.item')
            ->when($isDeptAdmin, function ($q) use ($allowedDeptIds) {
                $q->whereHas('departmentStock', fn ($dq) => $dq->whereIn('department_id', $allowedDeptIds));
            })
            ->select('department_stock_id', DB::raw('SUM(quantity_used) as total_used'))
            ->groupBy('department_stock_id')
            ->orderByDesc('total_used')
            ->take(6)
            ->get()
            ->map(function ($row) {
                $row->item = $row->departmentStock?->item;
                return $row;
            })
            ->filter(fn ($row) => $row->item !== null)
            ->values();

        /* ── GRAFIK PROCUREMENT BULANAN ── */
        $monthlyCounts = (clone $procurementQuery)
            ->whereYear('created_at', now()->year)
            ->selectRaw('MONTH(created_at) as month, COUNT(*) as total')
            ->groupBy('month')
            ->pluck('total', 'month')
            ->all();

        $purchaseChartLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $purchaseChartValues = collect(range(1, 12))
            ->map(fn ($m) => (int) ($monthlyCounts[$m] ?? 0))
            ->values()
            ->all();

        return view('dashboard.index', compact(
            'stats',
            'moduleTotals',
            'lowStockItems',
            'divisionReport',
            'usageChartData',
            'purchaseChartLabels',
            'purchaseChartValues'
        ));
    }
}