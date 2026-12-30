<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\DepartmentStock;
use App\Models\ProcurementRequest;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurchaseController extends Controller
{
    // Status PR 2 yang diizinkan untuk membuat PO (tanpa tahap pending_review_final / pending_final_sign)
    private const PO_ALLOWED_STATUSES = ['ready_to_print', 'final_approved', 'received', 'completed'];

    private function isAdminOrDeptAdmin(): bool
    {
        return auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Admin Departemen']);
    }

    private function isDraftNumber(?string $number): bool
    {
        $val = strtoupper(trim((string) $number));
        return $val === '' || str_starts_with($val, 'DRAFT-');
    }

    private function resolveFinalComparison(ProcurementRequest $procurement)
    {
        if ($procurement->relationLoaded('finalComparison') && $procurement->finalComparison) {
            return $procurement->finalComparison;
        }

        return $procurement->finalComparison()
            ->orderByDesc('is_selected')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Ambil daftar 3 kelompok tujuan alokasi inventory yang diizinkan:
     * Office (OFC), International/Exim (EXP), dan Domestic (DOM).
     */
    private function getAllowedAllocationDepartments()
    {
        return Department::where('is_active', true)
            ->where(function ($q) {
                $q->whereIn(DB::raw('UPPER(TRIM(code))'), ['OFC', 'EXP', 'DOM'])
                  ->orWhereIn(DB::raw('UPPER(TRIM(report_group))'), ['OFFICE', 'EXIM', 'DOMESTIC']);
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * Petakan sebuah Department ke target_inventory_type ('office', 'exim', 'domestic').
     * Mengembalikan null jika bukan salah satu dari 3 kelompok yang diizinkan.
     */
    private function mapDepartmentToInventoryType(?Department $department): ?string
    {
        if (!$department) {
            return null;
        }

        $code  = strtoupper(trim((string) $department->code));
        $group = strtoupper(trim((string) $department->report_group));

        if ($code === 'OFC' || $group === 'OFFICE') {
            return 'office';
        }

        if ($code === 'EXP' || $group === 'EXIM') {
            return 'exim';
        }

        if ($code === 'DOM' || $group === 'DOMESTIC') {
            return 'domestic';
        }

        return null;
    }

    /**
     * Cocokkan nama/kode/group departemen asal ke salah satu departemen alokasi yang diizinkan.
     */
    private function matchAllowedAllocationDepartment(?string $deptName, $allowedDepartments): ?Department
    {
        if (!$deptName) {
            return null;
        }

        $clean = strtoupper(trim($deptName));

        foreach ($allowedDepartments as $dept) {
            $code  = strtoupper(trim((string) $dept->code));
            $group = strtoupper(trim((string) $dept->report_group));
            $name  = strtoupper(trim((string) $dept->name));

            if (
                $clean === $code ||
                $clean === $group ||
                $clean === $name ||
                ($name !== '' && (str_contains($clean, $name) || str_contains($name, $clean)))
            ) {
                return $dept;
            }
        }

        return null;
    }

    /**
     * Susun saran departemen asal per PurchaseItem dari item/request asal pada ProcurementRequest,
     * dengan pengecualian untuk Office agar tidak dipaksa ke alokasi stok departemen operasional.
     */
    private function buildSuggestedItemAllocations(Purchase $purchase, $allowedDepartments): array
    {
        $suggestions = [];
        $procurement = $purchase->procurementRequest;
        $reqItems    = $procurement ? $procurement->items : collect();

        foreach ($purchase->items as $index => $poItem) {
            $matchedReqItem = $reqItems->first(function ($rItem) use ($poItem) {
                $rName = strtolower(trim((string) ($rItem->item_name ?? $rItem->name ?? $rItem->product_name ?? '')));
                $pName = strtolower(trim((string) ($poItem->product_name ?? '')));

                return $rName !== '' && $pName !== '' && (
                    $rName === $pName ||
                    str_contains($pName, $rName) ||
                    str_contains($rName, $pName)
                );
            }) ?? $reqItems->get($index);

            $deptObj  = $matchedReqItem?->department;
            $deptText = $deptObj?->name
                ?? ($matchedReqItem->department_name ?? $matchedReqItem->department ?? $procurement?->department?->name ?? null);

            $matchedDept = ($deptObj && $allowedDepartments->contains('id', $deptObj->id))
                ? $allowedDepartments->firstWhere('id', $deptObj->id)
                : $this->matchAllowedAllocationDepartment(is_string($deptText) ? $deptText : null, $allowedDepartments);

            $invType  = $this->mapDepartmentToInventoryType($matchedDept);
            $isOffice = $invType === 'office';

            $suggestions[$poItem->id] = [
                'is_office'       => $isOffice,
                'inv_type'        => $invType,
                'department_id'   => (!$isOffice && $matchedDept) ? $matchedDept->id : null,
                'department_name' => $matchedDept?->name ?? (is_string($deptText) ? $deptText : null),
            ];
        }

        return $suggestions;
    }

    private function validateProcurementForPo(ProcurementRequest $procurement): ?string
    {
        $finalComparison = $this->resolveFinalComparison($procurement);
        $currentStatus   = $finalComparison?->status ?? $procurement->status;

        if (!in_array($currentStatus, self::PO_ALLOWED_STATUSES, true)) {
            return 'Purchase Order can only be created from a validated Final PR (Ready to Print / Final Approved). Current status: ' . ($currentStatus ?? 'unknown') . '.';
        }

        if ($this->isDraftNumber($procurement->no) || $this->isDraftNumber($finalComparison?->final_number)) {
            return 'Nomor fix PR 1 dan Final PR harus diisi terlebih dahulu sebelum membuat PO.';
        }

        if (!$procurement->winnerVendor) {
            return 'Pilih vendor pemenang terlebih dahulu sebelum membuat PO.';
        }

        return null;
    }

    public function index(Request $request)
    {
        $user  = auth()->user();
        $query = Purchase::with(['vendor', 'procurementRequest.department'])->latest();

        if (!$user->hasAnyRole(['Super Admin', 'Admin'])) {
            if ($user->hasRole('Admin Departemen')) {
                $query->whereHas('procurementRequest', function ($q) use ($user) {
                    $q->where('department_id', $user->department_id);
                });
            } else {
                $query->whereHas('procurementRequest', function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                });
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('po_number', 'like', "%{$search}%")
                  ->orWhereHas('vendor', fn ($v) => $v->where('vendor_name', 'like', "%{$search}%"));
            });
        }

        $purchases = $query->paginate(15)->appends($request->all());

        return view('procurement.purchase.index', compact('purchases'));
    }

    public function create(ProcurementRequest $procurement)
    {
        if (!$this->isAdminOrDeptAdmin()) {
            abort(403, 'Only Admin can create a Purchase Order.');
        }

        $user = auth()->user();

        if ($user->hasRole('Admin Departemen') && $procurement->department_id !== $user->department_id) {
            abort(403, 'Anda tidak memiliki akses untuk membuat PO dari PR departemen lain.');
        }

        $procurement->loadMissing(['finalComparison', 'winnerVendor']);

        if ($error = $this->validateProcurementForPo($procurement)) {
            return redirect()
                ->route('procurement.show', $procurement)
                ->with('error', $error);
        }

        $existingPo = Purchase::where('procurement_request_id', $procurement->id)->first();
        if ($existingPo) {
            return redirect()
                ->route('procurement.purchases.show', $existingPo->id)
                ->with('error', 'PO untuk PR ini sudah dibuat (' . $existingPo->po_number . ').');
        }

        $procurement->load('vendors.items');
        return view('procurement.purchase.create', compact('procurement'));
    }

    public function store(Request $request, ProcurementRequest $procurement)
    {
        if (!$this->isAdminOrDeptAdmin()) {
            abort(403, 'Only Admin can create a Purchase Order.');
        }

        $user = auth()->user();

        if ($user->hasRole('Admin Departemen') && $procurement->department_id !== $user->department_id) {
            abort(403, 'Anda tidak memiliki akses untuk membuat PO dari PR departemen lain.');
        }

        $procurement->loadMissing(['finalComparison', 'winnerVendor']);

        if ($error = $this->validateProcurementForPo($procurement)) {
            return back()->with('error', 'Failed to create PO: ' . $error);
        }

        $existingPo = Purchase::where('procurement_request_id', $procurement->id)->first();
        if ($existingPo) {
            return redirect()
                ->route('procurement.purchases.show', $existingPo->id)
                ->with('error', 'PO untuk PR ini sudah dibuat (' . $existingPo->po_number . ').');
        }

        $validated = $request->validate([
            'vendor_id'         => 'required|exists:procurement_vendors,id',
            'po_number'         => 'required|string|unique:purchases,po_number',
            'order_date'        => 'required|date',
            'estimated_arrival' => 'nullable|date|after_or_equal:order_date',
            'received_date'     => 'nullable|date|after_or_equal:order_date',
            'notes'             => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $vendor = $procurement->vendors()->findOrFail($validated['vendor_id']);

            $payload = [
                'procurement_request_id' => $procurement->id,
                'vendor_id'              => $vendor->id,
                'po_number'              => $validated['po_number'],
                'order_date'             => $validated['order_date'],
                'estimated_arrival'      => $validated['estimated_arrival'] ?? null,
                'status'                 => 'ordered',
                'notes'                  => $validated['notes'] ?? null,
            ];

            if (Schema::hasColumn('purchases', 'received_date')) {
                $payload['received_date'] = $validated['received_date'] ?? null;
            }

            $purchase = Purchase::create($payload);

            foreach ($vendor->items as $item) {
                PurchaseItem::create([
                    'purchase_id'  => $purchase->id,
                    'product_name' => $item->product_name,
                    'qty_ordered'  => $item->quantity,
                    'unit_price'   => $item->unit_price,
                ]);
            }

            DB::commit();

            return redirect()
                ->route('procurement.purchases.show', $purchase->id)
                ->with('success', 'Purchase Order berhasil dibuat. Menunggu barang datang.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal membuat PO: ' . $e->getMessage());
        }
    }

    public function show(Purchase $purchase)
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Super Admin', 'Admin'])) {
            $procurement = $purchase->procurementRequest;
            if ($user->hasRole('Admin Departemen')) {
                if ($procurement->department_id !== $user->department_id) {
                    abort(403, 'Anda tidak memiliki akses ke PO departemen lain.');
                }
            } else {
                if ($procurement->user_id !== $user->id) {
                    abort(403, 'Anda tidak memiliki akses ke PO ini.');
                }
            }
        }

        $purchase->load(
            'items',
            'procurementRequest.items.department',
            'procurementRequest.finalComparison',
            'vendor'
        );

        // Hanya 3 tujuan alokasi yang diizinkan: Office, Exim, Domestic
        $allocationDepartments = $this->getAllowedAllocationDepartments();
        $suggestedAllocations  = $this->buildSuggestedItemAllocations($purchase, $allocationDepartments);

        return view('procurement.purchase.show', compact(
            'purchase',
            'allocationDepartments',
            'suggestedAllocations'
        ));
    }

    public function receive(Request $request, Purchase $purchase)
    {
        if (!$this->isAdminOrDeptAdmin()) {
            abort(403, 'Only Admin can process goods receipt.');
        }

        $user = auth()->user();

        if ($user->hasRole('Admin Departemen')) {
            $procurement = $purchase->procurementRequest;
            if ($procurement->department_id !== $user->department_id) {
                abort(403, 'Anda tidak memiliki akses ke PO departemen lain.');
            }
        }

        $validated = $request->validate([
            'received_date'                      => 'nullable|date',
            'items'                              => 'required|array',
            'items.*.id'                         => 'required|exists:purchase_items,id',
            'items.*.qty_received'               => 'required|integer|min:0',
            'items.*.qty_damaged'                => 'required|integer|min:0|lte:items.*.qty_received',
            'items.*.stock_item_id'              => 'nullable|exists:items,id',
            'items.*.breakdowns'                 => 'nullable|array',
            'items.*.breakdowns.*.department_id' => 'required_with:items.*.breakdowns|exists:departments,id',
            'items.*.breakdowns.*.qty_received'  => 'required_with:items.*.breakdowns|integer|min:0',
            'items.*.breakdowns.*.notes'         => 'nullable|string|max:500',
        ]);

        // Pre-load 3 departemen alokasi yang sah
        $allowedDepartments = $this->getAllowedAllocationDepartments()->keyBy('id');
        $hasAllocationTable = Schema::hasTable('inventory_allocations');

        DB::beginTransaction();
        try {
            $allReceived = true;

            foreach ($validated['items'] as $data) {
                $item = PurchaseItem::findOrFail($data['id']);

                $qtyReceived = (int) $data['qty_received'];
                $qtyDamaged  = (int) $data['qty_damaged'];

                $item->qty_received += $qtyReceived;
                $item->qty_damaged  += $qtyDamaged;
                $item->save();

                if ($item->qty_received < $item->qty_ordered) {
                    $allReceived = false;
                }

                if (!empty($data['breakdowns'])) {
                    $totalAlokasi = (int) collect($data['breakdowns'])->sum('qty_received');

                    if ($totalAlokasi > $qtyReceived) {
                        throw new \Exception("Total alokasi ({$totalAlokasi}) melebihi Qty Datang ({$qtyReceived}) untuk item {$item->product_name}.");
                    }

                    if ($totalAlokasi !== $qtyReceived) {
                        throw new \Exception("Total alokasi ({$totalAlokasi}) tidak sama dengan Qty Datang ({$qtyReceived}) untuk item {$item->product_name}.");
                    }

                    $stockItemId = $data['stock_item_id'] ?? null;
                    if (!$stockItemId) {
                        throw new \Exception("Pilih barang stok untuk item {$item->product_name} sebelum mengalokasikan ke inventory.");
                    }

                    foreach ($data['breakdowns'] as $bd) {
                        $qty = (int) $bd['qty_received'];
                        if ($qty <= 0) {
                            continue;
                        }

                        $targetDeptId = (int) $bd['department_id'];
                        $targetDept   = $allowedDepartments->get($targetDeptId);
                        $invType      = $this->mapDepartmentToInventoryType($targetDept);

                        // Tolak jika bukan Office, International/Exim, atau Domestic
                        if (!$targetDept || !$invType) {
                            $invalidName = Department::where('id', $targetDeptId)->value('name') ?? "ID {$targetDeptId}";
                            throw new \Exception("Tujuan alokasi '{$invalidName}' tidak diizinkan. Alokasi inventory hanya boleh ke: Office, International/Exim, atau Domestic.");
                        }

                        $departmentStock = DepartmentStock::firstOrCreate(
                            [
                                'department_id' => $targetDept->id,
                                'item_id'       => $stockItemId,
                            ],
                            ['stock' => 0]
                        );

                        $departmentStock->stock += $qty;
                        $departmentStock->save();

                        StockIn::create([
                            'department_stock_id' => $departmentStock->id,
                            'user_id'             => auth()->id(),
                            'quantity_in'         => $qty,
                            'note'                => 'Penerimaan PO ' . $purchase->po_number . ' → ' . strtoupper($invType),
                        ]);

                        // Catat ke tabel inventory_allocations jika tabel sudah dimigrasi
                        if ($hasAllocationTable) {
                            DB::table('inventory_allocations')->insert([
                                'goods_receipt_item_id' => $item->id,
                                'target_inventory_type' => $invType,
                                'target_division_id'    => $invType === 'office' ? null : $targetDept->id,
                                'quantity_allocated'    => $qty,
                                'allocated_by'          => auth()->id(),
                                'allocated_at'          => now(),
                                'notes'                 => $bd['notes'] ?? ('Alokasi PO ' . $purchase->po_number),
                                'created_at'            => now(),
                                'updated_at'            => now(),
                            ]);
                        }
                    }
                }
            }

            $purchaseUpdate = [
                'status' => $allReceived ? 'completed' : 'partially_received',
            ];

            if (Schema::hasColumn('purchases', 'received_date')) {
                $purchaseUpdate['received_date'] = $validated['received_date']
                    ?? $purchase->received_date
                    ?? now()->toDateString();
            }

            $purchase->update($purchaseUpdate);

            $procurementRequest = $purchase->procurementRequest;
            $finalComparison    = $procurementRequest ? $this->resolveFinalComparison($procurementRequest) : null;
            if (
                $allReceived
                && $finalComparison
                && in_array($finalComparison->status, ['ready_to_print', 'final_approved'], true)
            ) {
                $finalComparison->update(['status' => ProcurementRequest::STATUS_RECEIVED]);
            }

            DB::commit();
            return back()->with('success', 'Data penerimaan barang berhasil disimpan dan dialokasikan ke kelompok inventory (Office / Exim / Domestic).');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses penerimaan: ' . $e->getMessage())->withInput();
        }
    }
}
