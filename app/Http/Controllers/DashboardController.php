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
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index()
    {
        $user    = auth()->user();
        $isAdmin =$user->hasAnyRole(['Super Admin', 'Admin', 'Admin Departemen']);

        /* ═══════════════════════════════════════════════════════
           JIKA USER BIASA (STAFF) → TAMPILKAN DASHBOARD TRACKING
        ═══════════════════════════════════════════════════════ */
        if (! $isAdmin) {
            $myPRs = ProcurementRequest::where('user_id',$user->id);

            $my_pr_total    = (clone$myPRs)->count();
            $my_pr_pending  = (clone$myPRs)->where('status', 'pending')->count();
            $my_pr_approved = (clone$myPRs)->whereIn('status', [
                'approved', 'processed', 'pending_review_final',
                'pending_final_sign', 'final_approved', 'received', 'completed',
            ])->count();
            $my_pr_rejected = (clone$myPRs)->whereIn('status', ['rejected', 'revision'])->count();

            $recent_prs = (clone$myPRs)->latest()->take(5)->get();

            $most_used_items = ProcurementRequestItem::whereHas('procurementRequest', function ($q) use ($user) {
                    $q->where('user_id',$user->id);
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
           TENTUKAN CAKUPAN DIVISI (ADMIN GLOBAL VS ADMIN DEPARTEMEN)
        ═══════════════════════════════════════════════════════ */
        $canViewAllDepts = $user->hasAnyRole(['Super Admin', 'Admin']);$isDeptAdmin     = $user->hasRole('Admin Departemen') && !$canViewAllDepts;
        $allowedDeptIds  = [];

        if ($isDeptAdmin) {
            $dept =$user->department;

            if ($dept && filled($dept->report_group) && strtoupper(trim((string) $dept->report_group)) !== 'OPS') {$allowedDeptIds = Department::query()
                    ->where('type', '!=', 'parent')
                    ->where('report_group', $dept->report_group)
                    ->pluck('id')
                    ->map(fn ($id) => (int)$id)
                    ->all();
            }

            if (empty($allowedDeptIds) &&$user->department_id) {
                $allowedDeptIds = [(int)$user->department_id];
            }
        }

        // Helper untuk membatasi query modul ke divisi Admin Departemen
        $scopeByDivision = function ($query) use ($isDeptAdmin,$allowedDeptIds) {
            if (! $isDeptAdmin) {
                return $query;
            }

            if (empty($allowedDeptIds)) {
                return $query->whereRaw('1 = 0');
            }

            $model =$query->getModel();
            $table =$model->getTable();

            if (Schema::hasColumn($table, 'department_id')) {
                return $query->whereIn($table . '.department_id',$allowedDeptIds);
            }

            if (method_exists($model, 'user')) {
                return $query->whereHas('user', fn ($q) => $q->whereIn('department_id',$allowedDeptIds));
            }

            if (method_exists($model, 'procurementRequest')) {
                return $query->whereHas('procurementRequest', fn ($q) => $q->whereIn('department_id',$allowedDeptIds));
            }

            return $query;
        };

        /* ── BASE QUERY PER MODUL ── */
        $deptStockQuery     =$scopeByDivision(DepartmentStock::query());
        $procurementQuery   =$scopeByDivision(ProcurementRequest::query());
        $consumableQuery    =$scopeByDivision(ConsumableRequest::query());
        $cashAdvanceQuery   =$scopeByDivision(CashAdvance::query());
        $liquidationQuery   =$scopeByDivision(Liquidation::query());
        $reimbursementQuery =$scopeByDivision(Reimbursement::query());
        $purchaseQuery      =$scopeByDivision(Purchase::query());

        /* ── STOCK & ITEM METRICS ── */
        $totalItem =$isDeptAdmin
            ? (clone $deptStockQuery)->distinct('item_id')->count('item_id')
            : Item::count();

        $totalStock = (clone$deptStockQuery)->sum('stock') ?? 0;

        /* ── REPORT TOTAL STOCK PER DEPARTEMEN (KHUSUS ADMIN & SUPER ADMIN) ── */
        $departmentStockSummary = collect();
        if ($canViewAllDepts) {$departmentStockSummary = Department::query()
                ->leftJoin('department_stocks', 'departments.id', '=', 'department_stocks.department_id')
                ->select(
                    'departments.id',
                    'departments.code',
                    'departments.name',
                    'departments.report_group',
                    'departments.type',
                    DB::raw('COUNT(DISTINCT department_stocks.item_id) as total_items'),
                    DB::raw('COALESCE(SUM(department_stocks.stock), 0) as total_stock'),
                    DB::raw('SUM(CASE WHEN department_stocks.id IS NOT NULL AND department_stocks.stock <= 5 THEN 1 ELSE 0 END) as low_stock_count')
                )
                ->where(function ($q) {$q->where('departments.type', '!=', 'parent')
                      ->orWhereNotNull('department_stocks.id');
                })
                ->where('departments.is_active', true)
                ->groupBy(
                    'departments.id',
                    'departments.code',
                    'departments.name',
                    'departments.report_group',
                    'departments.type'
                )
                ->orderByDesc('total_stock')
                ->orderBy('departments.name')
                ->get();
        }

        $lowStockDeptStocks = (clone$deptStockQuery)
            ->with(['item.category', 'item.unit', 'department'])
            ->where('stock', '<=', 5)
            ->get();

        $lowStockItems = $lowStockDeptStocks->map(function ($deptStock) {
            $item =$deptStock->item;
            if ($item) {
                $item->current_stock =$deptStock->stock;
                $item->item_name     = $item->item_name . ' (' . ($deptStock->department->name ?? '') . ')';
            }
            return $item;
        })->filter();

        $lowStockCount = $lowStockDeptStocks->count();$totalVendor   = Vendor::where('is_active', true)->count();

        /* ── PENDING REQUEST & APPROVAL ── */
        $pendingProcurement   = (clone$procurementQuery)->where('status', 'pending')->count();
        $pendingConsumable    = (clone$consumableQuery)->where('status', 'pending')->count();
        $pendingCashAdvance   = (clone$cashAdvanceQuery)->where('status', 'pending')->count();
        $pendingLiquidation   = (clone$liquidationQuery)->where('status', 'pending')->count();
        $pendingReimbursement = (clone$reimbursementQuery)->where('status', 'pending')->count();

        $pendingReq =$pendingProcurement + $pendingConsumable +$pendingCashAdvance + $pendingLiquidation +$pendingReimbursement;
        $pendingApp = (clone$procurementQuery)->where('status', 'approved')->count()
                    + (clone $consumableQuery)->where('status', 'approved')->count();

        /* ── STATS UTAMA ── */
        $stats = [
            'total_item'       => $totalItem,
            'total_stock'      => $totalStock,
            'low_stock'        => $lowStockCount,
            'total_vendor'     => $totalVendor,
            'pending_request'  => $pendingReq,
            'pending_approval' => $pendingApp,
            'purchase_order'   => (clone $purchaseQuery)->count(),
            'goods_received'   => 0,
        ];

        /* ── BREAKDOWN PER MODUL ── */
        $moduleTotals = [
            // PROCUREMENT
            'procurement_total'      => (clone $procurementQuery)->count(),
            'procurement_pending'    => $pendingProcurement,
            'procurement_approved'   => (clone $procurementQuery)->where('status', 'approved')->count(),
            'procurement_rejected'   => (clone $procurementQuery)->where('status', 'rejected')->count(),

            // CONSUMABLE
            'consumable_total'       => (clone $consumableQuery)->count(),
            'consumable_pending'     => $pendingConsumable,
            'consumable_approved'    => (clone $consumableQuery)->where('status', 'approved')->count(),
            'consumable_rejected'    => (clone $consumableQuery)->where('status', 'rejected')->count(),

            // CASH ADVANCE
            'cash_advance_total'     => (clone $cashAdvanceQuery)->count(),
            'cash_advance_pending'   => $pendingCashAdvance,
            'cash_advance_approved'  => (clone $cashAdvanceQuery)->where('status', 'approved')->count(),
            'cash_advance_rejected'  => (clone $cashAdvanceQuery)->where('status', 'rejected')->count(),

            // LIQUIDATION
            'liquidation_total'      => (clone $liquidationQuery)->count(),
            'liquidation_pending'    => $pendingLiquidation,
            'liquidation_approved'   => (clone $liquidationQuery)->where('status', 'approved')->count(),
            'liquidation_rejected'   => (clone $liquidationQuery)->where('status', 'rejected')->count(),

            // REIMBURSEMENT
            'reimbursement_total'    => (clone $reimbursementQuery)->count(),
            'reimbursement_pending'  => $pendingReimbursement,
            'reimbursement_approved' => (clone $reimbursementQuery)->where('status', 'approved')->count(),
            'reimbursement_rejected' => (clone $reimbursementQuery)->where('status', 'rejected')->count(),
        ];

        return view('dashboard.index', compact(
            'stats',
            'moduleTotals',
            'lowStockItems',
            'departmentStockSummary'
        ));
    }
}
