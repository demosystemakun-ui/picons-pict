<?php

namespace App\Http\Controllers;

use App\Models\ProcurementRequest;
use App\Models\Purchase;
use App\Models\PurchaseItem;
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

        $groups = $procurements->map(function ($pr) use ($hasReceivedDate, $hasReceivedAt, $hasDeliveryDate) {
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
                    'qty'       => $item->quantity ?? 0,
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

        if ($status === 'delivered') {
            $groups = $groups->where('is_delivered', true)->values();
        } elseif ($status === 'pending') {
            $groups = $groups->where('is_delivered', false)->values();
        }

        $divisions = $this->consumableProcurementBaseQuery()
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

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
}