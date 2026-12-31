<?php

namespace App\Http\Controllers;

use App\Models\CashAdvance;
use App\Models\ConsumableRequest;
use App\Models\Department;
use App\Models\ProcurementComparison;
use App\Models\ProcurementRequest;
use App\Models\Purchase;
use App\Models\Signer;
use App\Models\User;
use App\Services\WhatsAppService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Throwable;

class ProcurementRequestController extends Controller
{
    private function isDraftNumber(?string $number): bool
    {
        $val = strtoupper(trim((string) $number));
        return $val === '' || str_starts_with($val, 'DRAFT-');
    }

    private function makeDraftNumber(string $stage, int $id): string
    {
        return sprintf('DRAFT-%s-%s-%04d', strtoupper($stage), now()->format('Ymd'), $id);
    }

    private function isFromConsumableRequest(ProcurementRequest $procurementRequest): bool
    {
        if (!empty($procurementRequest->is_consumable) || !empty($procurementRequest->consumable_request_id)) {
            return true;
        }

        if (($procurementRequest->source ?? '') === 'consumable') {
            return true;
        }

        if (in_array(strtolower(trim((string) ($procurementRequest->procurement_method ?? ''))), ['consumable', 'consumables'], true)) {
            return true;
        }

        $procurementRequest->loadMissing('items');
        return $procurementRequest->items->contains(fn ($it) => !empty($it->consumable_request_item_id));
    }

    /**
     * PR Manual = PR yang BUKAN berasal dari consumable.
     * Aturan lampiran:
     *  - PR Manual     : SEMUA screenshot yang diupload dijadikan lampiran (tidak difilter ke vendor pemenang).
     *  - PR Consumable : hanya screenshot milik vendor pemenang.
     */
    private function isManualPr(ProcurementRequest $procurementRequest): bool
    {
        return !$this->isFromConsumableRequest($procurementRequest);
    }

    /* ═══════════════════════════════════════════════════════════════════════
     * DAILY INVENTORY RECAP (default ikut departemen pemohon, admin bisa override)
     * ═══════════════════════════════════════════════════════════════════════ */

    /**
     * 
     * Peta tipe daily yang didukung.
     */
    private function dailyTypeMap(): array
    {
        return [
            'office'   => 'Office',
            'exim'     => 'Exim',
            'domestic' => 'Domestic',
        ];
    }

    /**
     * Tentukan daily_type default berdasarkan departemen / divisi pemohon PR.
     * - Divisi mengandung "exim"     → exim
     * - Divisi mengandung "domestic" → domestic
     * - Lainnya (office, head, dll)  → office
     */
    private function resolveDefaultDailyType(ProcurementRequest $procurementRequest): string
    {
        $division = strtolower(trim((string) (
            $procurementRequest->division
            ?: ($procurementRequest->department->name ?? '')
        )));

        if (str_contains($division, 'exim')) {
            return 'exim';
        }

        if (str_contains($division, 'domestic')) {
            return 'domestic';
        }

        return 'office';
    }

    /**
     * Tentukan daily_type final:
     * 1) Pilihan admin yang tersimpan di final comparison (override)
     * 2) Default dari departemen pemohon
     */
    private function resolveDailyType(ProcurementRequest $procurementRequest, ?ProcurementComparison $final = null): string
    {
        $valid = array_keys($this->dailyTypeMap());

        $saved = $final?->daily_type
            ?? $procurementRequest->finalComparison?->daily_type
            ?? null;

        if (is_string($saved) && in_array(strtolower(trim($saved)), $valid, true)) {
            return strtolower(trim($saved));
        }

        return $this->resolveDefaultDailyType($procurementRequest);
    }

    /**
     * Build data daily recap untuk tipe tertentu.
     * ⚠️ Sesuaikan query dengan tabel daily inventory Anda.
     */
private function buildDailyRecap(ProcurementRequest $procurementRequest, string $type): array
{
    $type  = in_array($type, array_keys($this->dailyTypeMap()), true) ? $type : 'office';
    $label = $this->dailyTypeMap()[$type] ?? 'Office';

    // 1. Cari ID departemen sesuai tipe yang dipilih admin (exim / domestic / office)
    $deptIds = \App\Models\Department::where(function ($q) use ($type) {
        $q->whereRaw('LOWER(report_group) = ?', [$type])
          ->orWhereRaw('LOWER(name) = ?', [$type]);
    })->pluck('id');

    // 2. Ambil data stok & barang dari department_stocks
    $rows = \App\Models\DepartmentStock::with(['item.unit'])
        ->whereIn('department_id', $deptIds)
        ->get()
        ->filter(fn ($ds) => $ds->item !== null)
        ->sortBy(fn ($ds) => strtolower($ds->item->item_name))
        ->values()
        ->map(fn ($ds) => [
            'name'  => $ds->item->item_name,
            'qty'   => 0, // bisa diganti sum stock_usages hari ini jika ada
            'unit'  => $ds->item->unit->name ?? ($ds->item->unit->code ?? 'Pcs'),
            'stock' => (int) $ds->stock,
        ])
        ->all();

    return [
        'type'  => $type,
        'label' => $label,
        'date'  => now()->format('d F Y'),
        'items' => $rows,
    ];
}


    /**
     * Endpoint AJAX untuk preview daily recap saat admin ganti dropdown di form Final PR.
     */
    public function dailyRecap(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You cannot access daily recap for this PR.');
        }

        $type = strtolower(trim((string) $request->query('type', 'office')));
        if (!in_array($type, array_keys($this->dailyTypeMap()), true)) {
            return response()->json(['error' => 'Invalid daily type'], 422);
        }

        return response()->json($this->buildDailyRecap($procurementRequest, $type));
    }

    /* ═══════════════════════════════════════════════════════════════════════ */

    private function buildConsumableSummaryHistory(ProcurementRequest $currentPr): array
    {
        if (!$this->isFromConsumableRequest($currentPr)) {
            return [];
        }

        $relations = ['items', 'finalComparison'];
        if (method_exists(ProcurementRequest::class, 'purchase')) {
            $relations[] = 'purchase';
        } elseif (method_exists(ProcurementRequest::class, 'purchases')) {
            $relations[] = 'purchases';
        }

        $prTable         = (new ProcurementRequest())->getTable();
        $hasIsConsumable = Schema::hasColumn($prTable, 'is_consumable');
        $hasConsReqId    = Schema::hasColumn($prTable, 'consumable_request_id');
        $hasProcMethod   = Schema::hasColumn($prTable, 'procurement_method');

        $purchaseTable   = (new Purchase())->getTable();
        $hasReceivedAt   = Schema::hasColumn($purchaseTable, 'received_at');
        $hasDeliveryDate = Schema::hasColumn($purchaseTable, 'delivery_date');
        $purchaseFk      = Schema::hasColumn($purchaseTable, 'procurement_request_id') ? 'procurement_request_id' : null;

        $records = ProcurementRequest::query()
            ->with($relations)
            ->where(function ($q) use ($hasIsConsumable, $hasConsReqId, $hasProcMethod) {
                $q->where('source', 'consumable')
                  ->orWhereHas('items', fn ($iq) => $iq->whereNotNull('consumable_request_item_id'));

                if ($hasIsConsumable) {
                    $q->orWhere('is_consumable', true);
                }
                if ($hasConsReqId) {
                    $q->orWhereNotNull('consumable_request_id');
                }
                if ($hasProcMethod) {
                    $q->orWhereIn('procurement_method', ['consumable', 'consumables']);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $purchasesByPr = $purchaseFk
            ? Purchase::whereIn($purchaseFk, $records->pluck('id'))->get()->groupBy($purchaseFk)
            : collect();

        return $records
            ->map(function ($pr) use ($currentPr, $hasReceivedAt, $hasDeliveryDate, $purchasesByPr) {
                $purchase = $pr->purchase
                    ?? (isset($pr->purchases) ? $pr->purchases->sortByDesc('id')->first() : null)
                    ?? $purchasesByPr->get($pr->id)?->sortByDesc('id')->first();

                $deliveryDateRaw = null;
                if ($purchase) {
                    if ($hasReceivedAt && !empty($purchase->received_at)) {
                        $deliveryDateRaw = $purchase->received_at;
                    } elseif ($hasDeliveryDate && !empty($purchase->delivery_date)) {
                        $deliveryDateRaw = $purchase->delivery_date;
                    }
                }

                $prStatus    = strtolower(trim((string) ($pr->status ?? '')));
                $finalStatus = strtolower(trim((string) ($pr->finalComparison?->status ?? '')));
                $isDelivered = !is_null($deliveryDateRaw)
                    || in_array($prStatus, ['received', 'completed', 'delivered'], true)
                    || in_array($finalStatus, ['received', 'completed', 'delivered'], true);

                if (!$isDelivered) {
                    return null;
                }

                $orderDateRaw = $purchase?->order_date
                    ?? $purchase?->created_at
                    ?? $pr->finalComparison?->request_date
                    ?? $pr->created_at;

                $effectiveDelivery = $deliveryDateRaw ?? $purchase?->updated_at ?? $pr->updated_at;

                $days = ($orderDateRaw && $effectiveDelivery)
                    ? Carbon::parse($orderDateRaw)->startOfDay()->diffInDays(Carbon::parse($effectiveDelivery)->startOfDay())
                    : null;

                $items = $pr->items->map(fn ($item) => [
                    'item_name' => $item->item_name ?? '-',
                    'qty'       => (float) ($item->quantity ?? 0),
                    'unit'      => $item->unit ?? '',
                ])->all();

                if (empty($items)) {
                    $items = [[
                        'item_name' => $pr->description ?? '-',
                        'qty'       => 1,
                        'unit'      => 'Unit',
                    ]];
                }

                return [
                    'id'               => $pr->id,
                    'is_current'       => (int) $pr->id === (int) $currentPr->id,
                    'pr_no'            => ltrim((string) ($pr->finalComparison?->final_number ?: $pr->no), '/'),
                    'pr_date'          => optional($pr->created_at)->format('d-M-y') ?? '-',
                    'division'         => $pr->division ?: '-',
                    'pic'              => $pr->request_by ?: ($pr->prepared_by ?: '-'),
                    'procurement_date' => optional($pr->created_at)->format('d-M-y') ?? '-',
                    'order_date'       => $orderDateRaw ? Carbon::parse($orderDateRaw)->format('d-M-y') : '-',
                    'delivery_date'    => $effectiveDelivery ? Carbon::parse($effectiveDelivery)->format('d-M-y') : '-',
                    'is_delivered'     => true,
                    'lead_time_days'   => $days,
                    'items'            => $items,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    private function normalizeCustomSignatures(Request $request): array
    {
        $raw = $request->input('signatures') ?? $request->input('custom_signatures');

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        if (is_array($raw)) {
            return collect($raw)
                ->filter(fn ($row) => is_array($row) && ($row['enabled'] ?? true) && trim((string) ($row['name'] ?? '')) !== '')
                ->values()
                ->map(fn ($row, $idx) => [
                    'role'       => trim((string) ($row['role'] ?? $row['position'] ?? 'Signer')),
                    'name'       => trim((string) ($row['name'] ?? '')),
                    'sort_order' => (int) ($row['sort_order'] ?? ($idx + 1)),
                    'enabled'    => true,
                ])
                ->all();
        }

        // Tidak ada signer yang dipilih => kosong (kotak default Ops. MGR & COO tetap dicetak kosong).
        // Fallback lama (ops_manager_name / coo_name / pic_name) sengaja dihapus agar nama lama tidak ikut tercetak.
        return [];
    }

    private function decodeSignaturesField($raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        } elseif ($raw instanceof \Illuminate\Support\Collection) {
            $raw = $raw->toArray();
        }

        if (!is_array($raw)) {
            return [];
        }

        return collect($raw)
            ->filter(fn ($row) => is_array($row) && (!isset($row['enabled']) || $row['enabled']))
            ->map(function ($row, $idx) {
                $role = trim((string) ($row['role'] ?? $row['position'] ?? 'Signer'));
                $name = trim((string) ($row['name'] ?? ''));
                return [
                    'role'       => $role,
                    'position'   => $role,
                    'name'       => $name,
                    'sort_order' => (int) ($row['sort_order'] ?? ($idx + 1)),
                    'approved'   => (bool) ($row['approved'] ?? false),
                ];
            })
            ->sortBy('sort_order')
            ->values()
            ->all();
    }

    private function signerOptions()
    {
        if (!class_exists(Signer::class) || !Schema::hasTable('signers')) {
            return collect();
        }

        $query = Signer::query();

        if (Schema::hasColumn('signers', 'is_active')) {
            $query->where('is_active', true);
        }

        if (Schema::hasColumn('signers', 'sort_order')) {
            $query->orderBy('sort_order');
        }

        return $query->orderBy('name')->get();
    }

    private function userOptions()
    {
        return User::with('department')->orderBy('name')->get();
    }

    private function canAccessProcurement(ProcurementRequest $procurementRequest, User $user): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'Admin'])) return true;
        if ($user->hasRole('Admin Departemen')) return (int) $procurementRequest->department_id === (int) $user->department_id;
        if ((int) $procurementRequest->user_id === (int) $user->id) return true;

        $cleanUserName = mb_strtolower(trim((string) $user->name));
        $cleanReqBy    = mb_strtolower(trim((string) $procurementRequest->request_by));
        return $cleanUserName !== '' && $cleanUserName === $cleanReqBy;
    }

    private function resolveRequester(Request $request, ?int $fallbackUserId = null, ?string $fallbackRequestBy = null): array
    {
        $authUser = auth()->user();
        $isAdmin  = $authUser?->hasAnyRole(['Super Admin', 'Admin']) ?? false;

        $selectedUser = null;
        if ($request->filled('requester_user_id')) {
            $selectedUser = User::find((int) $request->input('requester_user_id'));
        }

        $rawRequestBy = trim((string) $request->input('request_by', ''));
        if (!$selectedUser && $rawRequestBy !== '') {
            $selectedUser = User::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($rawRequestBy)])->first();
        }

        if ($selectedUser) {
            return [
                'user_id'    => (int) $selectedUser->id,
                'request_by' => $rawRequestBy !== '' ? $rawRequestBy : (string) $selectedUser->name,
            ];
        }

        if (!$isAdmin && $authUser) {
            return [
                'user_id'    => (int) $authUser->id,
                'request_by' => $rawRequestBy !== '' ? $rawRequestBy : (string) $authUser->name,
            ];
        }

        return [
            'user_id'    => $fallbackUserId ?? ($authUser?->id ? (int) $authUser->id : null),
            'request_by' => $rawRequestBy !== '' ? $rawRequestBy : (string) ($fallbackRequestBy ?? ''),
        ];
    }

    public function index(Request $request)
    {
        $user  = auth()->user();
        $query = ProcurementRequest::with('finalComparison')->latest();

        if ($user->hasAnyRole(['Super Admin', 'Admin'])) {
            // Semua data
        } elseif ($user->hasRole('Admin Departemen')) {
            $query->where('department_id', $user->department_id);
        } else {
            $cleanName = trim((string) $user->name);
            $query->where(function ($sub) use ($user, $cleanName) {
                $sub->where('user_id', $user->id);
                if ($cleanName !== '') {
                    $sub->orWhereRaw('LOWER(TRIM(request_by)) = ?', [mb_strtolower($cleanName)]);
                }
            });
        }

        if ($request->filled('stage')) {
            if ($request->stage === 'tahap1') {
                $query->whereDoesntHave('finalComparison')
                      ->whereIn('status', ['pending', 'approved', 'ready_to_print', 'revision', 'processed']);
            } elseif ($request->stage === 'final') {
                $query->whereHas('finalComparison', function ($q) {
                    $q->whereIn('status', ['draft', 'pending_review_final', 'ready_to_print', 'received', 'completed']);
                });
            }
        }

        $requests = $query->paginate(15)->appends($request->all());
        return view('procurement.index', compact('requests'));
    }

    public function approveFinalFormat(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You cannot approve this final PR format.');
        }

        $validated = $request->validate([
            'stage'        => 'nullable|string|max:100',
            'role'         => 'nullable|string|max:100',
            'notes'        => 'nullable|string|max:1000',
            'review_notes' => 'nullable|string|max:1000',
        ]);

        $user = auth()->user();
        $roleOrStage = strtolower(trim((string) ($validated['role'] ?? $validated['stage'] ?? '')));

        DB::beginTransaction();
        try {
            $updates = [];

            if ($roleOrStage !== '') {
                $flagMap = [
                    'ops'        => 'is_final_ops_approved',
                    'fem'        => 'is_final_fem_approved',
                    'coo'        => 'is_final_coo_approved',
                    'accounting' => 'is_accounting_approved',
                    'cfo'        => 'is_cfo_approved',
                    'ceo'        => 'is_ceo_approved',
                ];

                foreach ($flagMap as $keyword => $column) {
                    if (str_contains($roleOrStage, $keyword) && Schema::hasColumn('procurement_requests', $column)) {
                        $updates[$column] = true;
                        break;
                    }
                }
            }

            if (empty($updates) && $user) {
                $roleFlagMap = [
                    'Accounting Manager' => 'is_accounting_approved',
                    'CFO'                => 'is_cfo_approved',
                    'CEO'                => 'is_ceo_approved',
                ];

                foreach ($roleFlagMap as $roleName => $column) {
                    if ($user->hasRole($roleName) && Schema::hasColumn('procurement_requests', $column)) {
                        $updates[$column] = true;
                        break;
                    }
                }
            }

            $notes = $validated['notes'] ?? $validated['review_notes'] ?? null;
            if ($notes !== null && Schema::hasColumn('procurement_requests', 'review_notes')) {
                $updates['review_notes'] = $notes;
            }

            $final = $this->resolveFinalComparisonRecord($procurementRequest);
            if ($final) {
                $finalUpdates = ['is_selected' => 1];
                if (in_array($final->status, ['draft', 'pending_review_final', null, ''], true)) {
                    $finalUpdates['status'] = $this->isDraftNumber($final->final_number)
                        ? 'approved'
                        : 'ready_to_print';
                }
                $final->update($finalUpdates);
            }

            if (!empty($updates)) {
                $procurementRequest->update($updates);
            }

            DB::commit();

            $this->sendWhatsAppNotification($procurementRequest, 'approved');

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Final PR format approved.',
                    'data'    => $procurementRequest->fresh(),
                ]);
            }

            return back()->with('success', 'Final PR format berhasil di-approve.');
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('approveFinalFormat error for PR #' . $procurementRequest->id . ': ' . $e->getMessage());

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Failed to approve final PR format.'], 500);
            }

            return back()->with('error', 'Gagal approve Final PR format: ' . $e->getMessage());
        }
    }

    public function create()
    {
        $suggestedNo = 'DRAFT-PR1-' . now()->format('Ymd') . '-NEW';
        $departments = Department::orderBy('name')->get();
        $signers     = $this->signerOptions();
        $users       = $this->userOptions();
        $prefill     = session('prefill_pr_data');

        return view('procurement.create', compact('suggestedNo', 'departments', 'signers', 'users', 'prefill'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'create_mode' => 'nullable|in:single,bundle',
            'date' => 'required|date',
            'department_id' => 'required|exists:departments,id',
            'requester_user_id' => 'nullable|exists:users,id',
            'request_by' => 'required_without:requester_user_id|nullable|string|max:255',
            'prepared_by' => 'required|string|max:255',
            'description' => 'required|string|max:255',
            'procurement_method' => 'required|in:po,cash_advance,reimbursement',
            'order_type' => 'nullable|string|in:new_order,repeat_order,goods,services',
            'budget_type' => 'nullable|in:Budgeted,Non Budgeted',
            'background' => 'nullable|string',
            'purpose' => 'nullable|string',
            'required_spec' => 'nullable|string',
            'vendor_suggestion' => 'nullable|string',
            'target_purchase' => 'nullable|string',

            'signatures' => 'nullable|array',
            'signatures.*.role' => 'nullable|string|max:100',
            'signatures.*.name' => 'nullable|string|max:255',
            'signatures.*.enabled' => 'nullable|boolean',
            'custom_signatures' => 'nullable|array',
            'custom_signatures.*.role' => 'nullable|string|max:100',
            'custom_signatures.*.name' => 'nullable|string|max:255',
            'custom_signatures_json' => 'nullable|string',
            'pic_name' => 'nullable|string|max:255',
            'ops_manager_name' => 'nullable|string|max:255',
            'fem_manager_name' => 'nullable|string|max:255',
            'coo_name' => 'nullable|string|max:255',

            'items' => 'nullable|array',
            'items.*.item_name' => 'required_with:items|string|max:255',
            'items.*.brand' => 'nullable|string|max:255',
            'items.*.type' => 'nullable|string|max:255',
            'items.*.model' => 'nullable|string|max:255',
            'items.*.capacity' => 'nullable|string|max:255',
            'items.*.specs' => 'nullable|string',
            'items.*.item_requirement_note' => 'nullable|string',
            'items.*.quantity' => 'required_with:items|numeric|min:0.01',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.consumable_request_item_id' => 'nullable|integer',
            'items.*.department_id' => 'nullable|integer',
            'consumable_request_ids' => 'nullable|array',
            'consumable_request_ids.*' => 'exists:consumable_requests,id',
        ]);

        $isBundle = ($request->input('create_mode') === 'bundle') || $request->boolean('with_final_pr');

        DB::beginTransaction();
        try {
            $orderType        = $request->input('order_type');
            $department       = Department::findOrFail($validated['department_id']);
            $requester        = $this->resolveRequester($request);
            $customSignatures = $this->normalizeCustomSignatures($request);

            $validated['user_id']         = $requester['user_id'];
            $validated['request_by']      = $requester['request_by'];
            $validated['division']        = $department->name;
            $validated['is_new_order']    = ($orderType === 'new_order');
            $validated['is_repeat_order'] = ($orderType === 'repeat_order');
            $validated['is_goods']        = ($orderType === 'goods');
            $validated['is_services']     = ($orderType === 'services');
            $validated['status']          = 'pending';
            $validated['source']          = $request->has('consumable_request_ids') ? 'consumable' : 'manual';
            $validated['no']              = 'DRAFT-PR1-' . now()->format('Ymd') . '-TMP';

            if (Schema::hasColumn('procurement_requests', 'custom_signatures')) {
                $validated['custom_signatures'] = $customSignatures;
            }

            $itemsData = $validated['items'] ?? [];
            if (empty($itemsData) && $request->filled('item_name')) {
                $itemsData[] = [
                    'item_name'             => $request->input('item_name'),
                    'item_requirement_note' => $request->input('item_requirement_note'),
                    'quantity'              => $request->input('quantity', 1),
                    'unit'                  => $request->input('unit', 'Pcs'),
                ];
            }

            $validated['item_name'] = count($itemsData) > 1 ? '(Multiple Items - View Details)' : ($itemsData[0]['item_name'] ?? '-');
            $validated['item_requirement_note'] = count($itemsData) > 1 ? '(Multiple Items - View Details)' : ($itemsData[0]['item_requirement_note'] ?? null);
            $validated['quantity'] = collect($itemsData)->sum('quantity');

            unset(
                $validated['create_mode'],
                $validated['requester_user_id'],
                $validated['order_type'],
                $validated['items'],
                $validated['consumable_request_ids'],
                $validated['signatures'],
                $validated['custom_signatures_json']
            );

            $procurementRequest = ProcurementRequest::create($validated);
            $procurementRequest->update(['no' => $this->makeDraftNumber('PR1', $procurementRequest->id)]);

            foreach ($itemsData as $item) {
                $procurementRequest->items()->create([
                    'item_name'                  => $item['item_name'],
                    'brand'                      => $item['brand'] ?? null,
                    'type'                       => $item['type'] ?? null,
                    'model'                      => $item['model'] ?? null,
                    'capacity'                   => $item['capacity'] ?? null,
                    'specs'                      => $item['specs'] ?? null,
                    'item_requirement_note'      => $item['item_requirement_note'] ?? null,
                    'quantity'                   => $item['quantity'],
                    'unit'                       => $item['unit'] ?? 'Pcs',
                    'consumable_request_item_id' => $item['consumable_request_item_id'] ?? null,
                    'department_id'              => $item['department_id'] ?? null,
                ]);
            }

            if ($request->has('consumable_request_ids')) {
                ConsumableRequest::whereIn('id', $request->consumable_request_ids)
                    ->update(['status' => 'converted', 'pr_generated_at' => now()]);
            }

            if ($isBundle) {
                // Default daily_type: ikut departemen pemohon (admin bisa override di form Final PR)
                $defaultDailyType = $this->resolveDefaultDailyType($procurementRequest);

                $finalData = [
                    'procurement_request_id' => $procurementRequest->id,
                    'vendor_name'            => $procurementRequest->vendor_suggestion ?: '-',
                    'request_date'           => $procurementRequest->date,
                    'request_by'             => $procurementRequest->request_by,
                    'division'               => $procurementRequest->division,
                    'prepared_by'            => $procurementRequest->prepared_by,
                    'final_description'      => $procurementRequest->description,
                    'budget_type'            => $procurementRequest->budget_type ?: 'Budgeted',
                    'total_price'            => 0,
                    'final_number'           => $this->makeDraftNumber('PR2', $procurementRequest->id),
                    'status'                 => 'draft',
                    'is_selected'            => 1,
                ];

                if (Schema::hasColumn('procurement_comparisons', 'daily_type')) {
                    $finalData['daily_type'] = $defaultDailyType;
                }

                if (Schema::hasColumn('procurement_comparisons', 'custom_signatures')) {
                    $finalData['custom_signatures'] = $customSignatures;
                } elseif (Schema::hasColumn('procurement_comparisons', 'custom_signatures_json')) {
                    $finalData['custom_signatures_json'] = json_encode($customSignatures);
                }

                $finalComparison = ProcurementComparison::create($finalData);

                if ($procurementRequest->procurement_method === 'cash_advance') {
                    $ca = CashAdvance::create([
                        'procurement_request_id' => $procurementRequest->id,
                        'number'                 => $this->makeDraftNumber('CA', $procurementRequest->id),
                        'request_date'           => now(),
                        'requested_by'           => $procurementRequest->request_by,
                        'department'             => $department->name,
                        'cost_department'        => $department->name,
                        'status'                 => 'pending',
                        'notes'                  => 'Draft bundle dari ' . $procurementRequest->no . ' / ' . $finalComparison->final_number,
                    ]);

                    foreach ($itemsData as $item) {
                        $ca->items()->create([
                            'item_description' => $item['item_name'],
                            'qty'              => $item['quantity'],
                            'unit'             => $item['unit'] ?? 'Pcs',                             'price'            => 0,
                            'purpose'          => $item['item_requirement_note'] ?? $procurementRequest->description,
                        ]);
                    }
                }
            }

            $this->notifyAdminsNewPr($procurementRequest);
            DB::commit();

            if ($isBundle) {
                return redirect()
                    ->route('procurement.comparisons.index', ['procurement' => $procurementRequest->id])
                    ->with('success', 'PR 1 & Draft PR 2 berhasil dibuat dalam 1 langkah (nomor draft aktif).');
            }

            return redirect()
                ->route('procurement.show', $procurementRequest)
                ->with('success', 'PR berhasil dibuat dengan nomor draft: ' . $procurementRequest->no);
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Store PR Error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Failed to create PR: ' . $e->getMessage());
        }
    }

    public function updateNumber(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!auth()->user()->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can edit PR number.');
        }

        $prefix = trim((string) $request->input('no_prefix'));
        $suffix = trim((string) $request->input('no_suffix'));

        if ($suffix === '') {
            $divisionCode = 'OPS/PICT';
            if (!empty($procurementRequest->no) && !$this->isDraftNumber($procurementRequest->no)) {
                $parts = explode('/PR/', $procurementRequest->no);
                if (count($parts) === 2) {
                    $suffixParts = explode('-', $parts[1]);
                    if (!empty($suffixParts[0])) {
                        $divisionCode = $suffixParts[0];
                    }
                }
            }

            $romawiMap = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
            $romawi = $romawiMap[(int) date('n')] ?? '';
            $year = date('Y');
            $suffix = $divisionCode . '-' . $romawi . '-' . $year;
        }

        $fullNumber = $prefix . '/PR/' . $suffix;

        $request->validate([
            'no_prefix' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($fullNumber, $procurementRequest) {
                    $existsInNo = ProcurementRequest::where('no', $fullNumber)->where('id', '!=', $procurementRequest->id)->exists();
                    $existsInFinal = ProcurementComparison::where('final_number', $fullNumber)->where('procurement_request_id', '!=', $procurementRequest->id)->exists();
                    if ($existsInNo || $existsInFinal) {
                        $fail('Nomor PR ini sudah digunakan.');
                    }
                },
            ],
        ], ['no_prefix.required' => 'Nomor urut PR wajib diisi.']);

        $nextStatus = $procurementRequest->status === 'approved' ? 'ready_to_print' : $procurementRequest->status;
        $procurementRequest->update(['no' => $fullNumber, 'status' => $nextStatus]);

        return back()->with('success', 'Nomor PR berhasil diperbarui menjadi ' . $fullNumber . ($nextStatus === 'ready_to_print' ? ' (Ready to Print).' : '.'));
    }

    public function show(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You do not have access to this PR.');
        }

        $procurementRequest->load('items', 'vendors', 'winnerVendor', 'finalComparison', 'attachments');
        return view('procurement.show', compact('procurementRequest'));
    }

    public function edit(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You do not have access to edit this PR.');
        }

        $procurementRequest->load('items');
        $departments = Department::orderBy('name')->get();
        $signers     = $this->signerOptions();
        $users       = $this->userOptions();

        return view('procurement.edit', compact('procurementRequest', 'departments', 'signers', 'users'));
    }

    public function update(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You do not have access to update this PR.');
        }

        $user    = auth()->user();
        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);

        $rules = [
            'date' => 'required|date',
            'department_id' => 'required|exists:departments,id',
            'requester_user_id' => 'nullable|exists:users,id',
            'request_by' => 'required_without:requester_user_id|nullable|string|max:255',
            'prepared_by' => 'required|string|max:255',
            'description' => 'required|string|max:255',
            'procurement_method' => 'required|in:po,cash_advance,reimbursement',
            'order_type' => 'nullable|string|in:new_order,repeat_order,goods,services',
            'background' => 'nullable|string',
            'purpose' => 'nullable|string',
            'required_spec' => 'nullable|string',
            'vendor_suggestion' => 'nullable|string',
            'target_purchase' => 'nullable|string',

            'signatures' => 'nullable|array',
            'signatures.*.role' => 'nullable|string|max:100',
            'signatures.*.name' => 'nullable|string|max:255',
            'signatures.*.enabled' => 'nullable|boolean',
            'custom_signatures' => 'nullable|array',
            'custom_signatures.*.role' => 'nullable|string|max:100',
            'custom_signatures.*.name' => 'nullable|string|max:255',
            'custom_signatures_json' => 'nullable|string',
            'pic_name' => 'nullable|string|max:255',
            'ops_manager_name' => 'nullable|string|max:255',
            'fem_manager_name' => 'nullable|string|max:255',
            'coo_name' => 'nullable|string|max:255',

            'items' => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.brand' => 'nullable|string|max:255',
            'items.*.type' => 'nullable|string|max:255',
            'items.*.model' => 'nullable|string|max:255',
            'items.*.capacity' => 'nullable|string|max:255',
            'items.*.specs' => 'nullable|string',
            'items.*.item_requirement_note' => 'nullable|string',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.consumable_request_item_id' => 'nullable|integer',
            'items.*.department_id' => 'nullable|integer',
            'items.*.picture' => 'nullable|image|max:2048',
            'items.*.existing_picture' => 'nullable|string',
        ];

        if ($isAdmin) {
            $rules['no'] = [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($procurementRequest) {
                    $cleanValue = trim((string) $value);
                    $existsInNo = ProcurementRequest::where('no', $cleanValue)
                        ->where('id', '!=', $procurementRequest->id)
                        ->exists();
                    $existsInFinal = ProcurementComparison::where('final_number', $cleanValue)->where('procurement_request_id', '!=', $procurementRequest->id)->exists();
                    if ($existsInNo || $existsInFinal) {
                        $fail('Nomor PR ini sudah digunakan.');
                    }
                },
            ];
        }

        $validated = $request->validate($rules);

        DB::beginTransaction();
        try {
            if ($procurementRequest->status === 'revision') {
                $validated['status'] = 'pending';
                $validated['review_notes'] = null;
            }

            $orderType  = $request->input('order_type');
            $department = Department::findOrFail($validated['department_id']);
            $requester  = $this->resolveRequester($request, $procurementRequest->user_id, $procurementRequest->request_by);

            $validated['user_id']         = $requester['user_id'];
            $validated['request_by']      = $requester['request_by'];
            $validated['division']        = $department->name;
            $validated['is_new_order']    = ($orderType === 'new_order');
            $validated['is_repeat_order'] = ($orderType === 'repeat_order');
            $validated['is_goods']        = ($orderType === 'goods');
            $validated['is_services']     = ($orderType === 'services');

            if (Schema::hasColumn('procurement_requests', 'custom_signatures')) {
                $validated['custom_signatures'] = $this->normalizeCustomSignatures($request);
            }

            if ($isAdmin && isset($validated['no'])) {
                $newNo = trim((string) $validated['no']);
                $validated['no'] = $newNo;
                if ($procurementRequest->status === 'approved' && !$this->isDraftNumber($newNo)) {
                    $validated['status'] = 'ready_to_print';
                }
            } else {
                unset($validated['no']);
            }

            $items = $validated['items'];
            unset(
                $validated['requester_user_id'],
                $validated['order_type'],
                $validated['items'],
                $validated['signatures'],
                $validated['custom_signatures_json']
            );

            $validated['item_name'] = count($items) > 1 ? '(Multiple Items - See Attachment Details)' : $items[0]['item_name'];
            $validated['item_requirement_note'] = count($items) > 1 ? '(Multiple Items - See Attachment Details)' : ($items[0]['item_requirement_note'] ?? null);
            $validated['quantity'] = collect($items)->sum('quantity');

            $procurementRequest->update($validated);

            // Sinkronkan penandatangan ke Final PR (PR 2) selama masih draft, supaya hasil cetak tidak memakai data lama.
            $draftFinal = $this->resolveFinalComparisonRecord($procurementRequest);
            if ($draftFinal && $this->isDraftNumber($draftFinal->final_number)) {
                $syncSigs = $this->normalizeCustomSignatures($request);
                if (Schema::hasColumn('procurement_comparisons', 'custom_signatures')) {
                    $draftFinal->update(['custom_signatures' => $syncSigs]);
                } elseif (Schema::hasColumn('procurement_comparisons', 'custom_signatures_json')) {
                    $draftFinal->update(['custom_signatures_json' => json_encode($syncSigs)]);
                }
            }

            foreach ($procurementRequest->items as $oldItem) {
                if ($oldItem->picture && Storage::disk('r2')->exists($oldItem->picture)) {
                    Storage::disk('r2')->delete($oldItem->picture);
                }
            }
            $procurementRequest->items()->delete();

            foreach ($request->items as $index => $itemData) {
                $picturePath = $itemData['existing_picture'] ?? null;
                if ($request->hasFile("items.{$index}.picture")) {
                    if ($picturePath && Storage::disk('r2')->exists($picturePath)) {
                        Storage::disk('r2')->delete($picturePath);
                    }
                    $pic = $request->file("items.{$index}.picture");
                    $picName = time() . '_' . $index . '_' . preg_replace('/\s+/', '_', $pic->getClientOriginalName());
                    $picturePath = $pic->storeAs('attachments/procurement-items', $picName, 'r2');
                }

                $procurementRequest->items()->create([
                    'item_name'                  => $itemData['item_name'],
                    'brand'                      => $itemData['brand'] ?? null,
                    'type'                       => $itemData['type'] ?? null,
                    'model'                      => $itemData['model'] ?? null,
                    'capacity'                   => $itemData['capacity'] ?? null,
                    'specs'                      => $itemData['specs'] ?? null,
                    'item_requirement_note'      => $itemData['item_requirement_note'] ?? null,
                    'quantity'                   => $itemData['quantity'],
                    'unit'                       => $itemData['unit'] ?? 'Pcs',
                    'consumable_request_item_id' => $itemData['consumable_request_item_id'] ?? null,
                    'department_id'              => $itemData['department_id'] ?? null,
                    'picture'                    => $picturePath,
                ]);
            }

            DB::commit();
            return redirect()->route('procurement.show', $procurementRequest)->with('success', 'Procurement Request updated successfully.');
        } catch (Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Failed to update PR: ' . $e->getMessage());
        }
    }

 public function destroy(ProcurementRequest $procurementRequest)
{
    $user = auth()->user();

    if (!$this->canAccessProcurement($procurementRequest, $user)) {
        abort(403, 'You do not have access to delete this PR.');
    }

    $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);
    $isOwner = (int) $procurementRequest->user_id === (int) $user->id
        || (filled($user->name)
            && mb_strtolower(trim((string) $user->name)) === mb_strtolower(trim((string) $procurementRequest->request_by)));

    // Admin bisa hapus status apa pun (termasuk Processed & Ready to Print).
    // Non-admin hanya bisa hapus miliknya sendiri saat masih draft/pending/revision/rejected.
    if (!$isAdmin) {
        $allowedOwnerDelete = $isOwner && $this->isDraftNumber($procurementRequest->no)
            && in_array($procurementRequest->status, ['pending', 'revision', 'rejected'], true);

        if (!$allowedOwnerDelete) {
            abort(403, 'This request cannot be deleted.');
        }
    }

    DB::beginTransaction();
    try {
        foreach ($procurementRequest->items as $item) {
            if ($item->picture && Storage::disk('r2')->exists($item->picture)) {
                Storage::disk('r2')->delete($item->picture);
            }
        }

        foreach ($procurementRequest->vendors as $vendor) {
            if (method_exists($vendor, 'items')) {
                $vendor->items()->delete();
            }
        }

        $procurementRequest->items()->delete();
        $procurementRequest->vendors()->delete();
        $procurementRequest->attachments()->delete();

        if (method_exists($procurementRequest, 'documents')) {
            $procurementRequest->documents()->delete();
        }

        if (method_exists($procurementRequest, 'finalComparison') && $procurementRequest->finalComparison) {
            $procurementRequest->finalComparison()->delete();
        }

        $procurementRequest->delete();

        DB::commit();

        return redirect()->route('procurement.index')
            ->with('success', 'Procurement request deleted permanently.');
    } catch (Throwable $e) {
        DB::rollBack();
        Log::error('Delete PR Error #' . $procurementRequest->id . ': ' . $e->getMessage());
        return back()->with('error', 'Failed to delete PR: ' . $e->getMessage());
    }
}
    public function print(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->mapToPrintData($procurementRequest);
        $isDraft = $this->isDraftNumber($procurementRequest->no);
        return view('procurement.print', compact('procurement', 'isDraft'));
    }

    public function printBundle(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $pr1 = $this->mapToPrintData($procurementRequest);
        $finalRecord = $this->resolveFinalComparisonRecord($procurementRequest);
        $finalData = $this->buildFinalPrViewData($procurementRequest);

        $isDraft = $this->isDraftNumber($procurementRequest->no)
            || ($finalRecord && $this->isDraftNumber($finalRecord->final_number));

        return view('procurement.print-bundle', compact('procurementRequest', 'pr1', 'finalRecord', 'finalData', 'isDraft'));
    }

    private function resolveFinalComparisonRecord(ProcurementRequest $procurementRequest): ?ProcurementComparison
    {
        if ($procurementRequest->relationLoaded('finalComparison') && $procurementRequest->finalComparison) {
            return $procurementRequest->finalComparison;
        }

        $direct = $procurementRequest->finalComparison()->first();
        if ($direct) return $direct;

        return ProcurementComparison::where('procurement_request_id', $procurementRequest->id)
            ->orderByDesc('is_selected')
            ->orderByDesc('id')
            ->first();
    }

    private function resolveAttachmentPublicUrl(array $att): ?string
{
    $path = (string) ($att['file_path'] ?? '');
    if ($path === '') return null;
    if (preg_match('#^https?://#i', $path)) return $path;

    $path     = ltrim($path, '/');
    $diskName = (string) ($att['disk'] ?? '') ?: 'r2';

    try {
        if ($diskName === 'r2') {
            $base = rtrim((string) config('filesystems.disks.r2.url'), '/');

            // Pakai domain publik R2 kalau memang diisi
            if (preg_match('#^https?://#i', $base) && !str_contains($base, 'cloudflarestorage.com')) {
                return $base . '/' . $path;
            }

            // Kalau kosong: URL bertanda tangan sementara (bucket boleh privat)
            return Storage::disk('r2')->temporaryUrl($path, now()->addHours(2));
        }

        return Storage::disk($diskName)->url($path);
    } catch (Throwable $e) {
        Log::warning("Gagal membuat URL lampiran (disk {$diskName}): " . $e->getMessage());
        return null;
    }
}

    private function resolveAttachmentDataUri(array $att): ?string
    {
        $path = $att['file_path'] ?? $att['path'] ?? $att['image_path'] ?? $att['url'] ?? null;
        if (!$path) return null;

        $diskName = (string) ($att['disk'] ?? '') ?: 'r2';

        try {
            if (!str_starts_with($path, 'http://') && !str_starts_with($path, 'https://')) {
                $disk = Storage::disk($diskName);
                if ($disk->exists($path)) {
                    $binary = $disk->get($path);
                    $mime   = $disk->mimeType($path) ?: 'image/jpeg';
                    return 'data:' . $mime . ';base64,' . base64_encode($binary);
                }
            }
            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                $binary = @file_get_contents($path);
                if ($binary !== false) {
                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $mime  = $finfo->buffer($binary) ?: 'image/jpeg';
                    return 'data:' . $mime . ';base64,' . base64_encode($binary);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Gagal memuat gambar lampiran: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Filter lampiran ke vendor pemenang.
     * HANYA dipakai untuk PR Consumable. PR Manual memakai semua lampiran (lihat buildFinalPrViewData).
     */
    private function filterAttachmentsForWinner(ProcurementRequest $procurementRequest)
    {
        $procurementRequest->loadMissing('winnerVendor', 'attachments.vendor');
        $winner      = $procurementRequest->winnerVendor;
        $attachments = $procurementRequest->attachments ?? collect();

        if (!$winner || $attachments->isEmpty()) {
            return collect();
        }

        $winnerId = (int) $winner->id;
        $winnerKeywords = collect([
            strtolower((string) ($winner->marketplace ?? '')),
            strtolower((string) ($winner->vendor_name ?? '')),
            strtolower((string) ($winner->company_name ?? '')),
        ])->flatMap(function ($str) {
            $str = preg_replace('/\b(official|store|mall|id|indonesia)\b/i', ' ', $str);
            return array_filter(preg_split('/[\s\-\/_,]+/', trim((string) $str)));
        })->filter(fn ($k) => strlen($k) >= 3)->unique()->values();

        return $attachments->filter(function ($att) use ($winnerId, $winnerKeywords) {
            $attVendorId = $att->procurement_vendor_id ?? ($att->vendor_id ?? null);
            if ($attVendorId !== null && (string) $attVendorId !== '') {
                return (int) $attVendorId === $winnerId;
            }

            $haystack = strtolower(implode(' ', [
                (string) ($att->mode ?? ''),
                (string) ($att->original_name ?? ''),
                (string) ($att->file_path ?? ''),
                (string) ($att->notes ?? ''),
                (string) ($att->vendor?->marketplace ?? ''),
                (string) ($att->vendor?->vendor_name ?? ''),
            ]));

            foreach ($winnerKeywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    /**
     * Pilih lampiran yang dicetak:
     *  - PR Manual     => SEMUA lampiran (Shopee, Monotaro, Tokopedia, Other) tetap dibawa.
     *  - PR Consumable => hanya lampiran vendor pemenang.
     */
    private function resolveAttachmentsForPrint(ProcurementRequest $procurementRequest, bool $isManualPr)
    {
        $procurementRequest->loadMissing('attachments.vendor');

        if ($isManualPr) {
            return ($procurementRequest->attachments ?? collect())
                ->sortBy(fn ($a) => [(int) ($a->sort_order ?? 0), (int) ($a->id ?? 0)])
                ->values();
        }

        return $this->filterAttachmentsForWinner($procurementRequest);
    }

    private function buildFinalPrViewData(ProcurementRequest $procurementRequest, bool $embedImages = true): array
    {
        $procurement = $this->mapToPrintData($procurementRequest);
        $procurementRequest->load('items', 'vendors.items', 'winnerVendor.items', 'finalComparison', 'attachments.vendor');

        $final  = $this->resolveFinalComparisonRecord($procurementRequest);
        $winner = $procurementRequest->winnerVendor;

        $isConsumablePr = $this->isFromConsumableRequest($procurementRequest);
        $isManualPr     = !$isConsumablePr;

        $procurement['no']          = ltrim((string) ($final?->final_number ?: $procurementRequest->no), '/');
        $procurement['pr_awal_no']  = ltrim((string) ($procurementRequest->no ?? ''), '/');
        $procurement['date']        = optional($final?->request_date ?? $procurementRequest->date)->format('d F Y');
        $procurement['request_by']  = $final?->request_by ?: $procurementRequest->request_by;
        $procurement['division']    = $final?->division ?: $procurementRequest->division;
        $procurement['department_id'] = $procurementRequest->department_id;
        $procurement['prepared_by'] = $final?->prepared_by ?: $procurementRequest->prepared_by;
        $procurement['description'] = $final?->final_description ?: $procurementRequest->description;

        $procurement['budget_type']         = $final?->budget_type ?: ($procurementRequest->budget_type ?? '');
        $procurement['final_number']        = $final?->final_number ?? '';
        $procurement['accounting_mgr_name'] = $final?->accounting_mgr_name ?? '';
        $procurement['cfo_name']            = $final?->cfo_name ?? '';
        $procurement['ceo_name']            = $final?->ceo_name ?? '';

        /* ═══ DAILY INVENTORY RECAP ═══
         * Default: ikut departemen/divisi pemohon PR (bukan admin login)
         * Override: kolom daily_type yang tersimpan di final comparison
         */
        $dailyType        = $this->resolveDailyType($procurementRequest, $final);
        $dailyTypeMap     = $this->dailyTypeMap();
        $procurement['daily_type']       = $dailyType;
        $procurement['daily_type_label'] = $dailyTypeMap[$dailyType] ?? 'Office';
        $procurement['daily_recap']      = $this->buildDailyRecap($procurementRequest, $dailyType);
        $procurement['daily_type_map']   = $dailyTypeMap;

        $procurement['items'] = $procurementRequest->items->isNotEmpty()
            ? $procurementRequest->items->map(fn ($item) => [
                'id'        => $item->id,
                'item_name' => $item->item_name,
                'brand'     => $item->brand,
                'type'      => $item->type,
                'model'     => $item->model,
                'quantity'  => (float) $item->quantity,
                'unit'      => $item->unit ?? 'Pcs',
            ])->toArray()
            : [[
                'id'        => null,
                'item_name' => $procurementRequest->item_name,
                'brand'     => null,
                'type'      => null,
                'model'     => null,
                'quantity'  => (float) ($procurementRequest->quantity ?? 1),
                'unit'      => 'Pcs',
            ]];

        $procurement['vendors'] = $procurementRequest->vendors()->orderBy('total_price')->get()->map(fn ($v) => [
            'id'                 => $v->id,
            'vendor_name'        => $v->vendor_name,
            'marketplace'        => $v->marketplace,
            'company_name'       => $v->company_name,
            'payment_method'     => $v->payment_method,
            'payment_bank'       => $v->payment_bank,
            'estimated_delivery' => $v->estimated_delivery,
            'subtotal'           => (float) $v->subtotal,
            'shipping_cost'      => (float) $v->shipping_cost,
            'discount_voucher'   => (float) $v->discount_voucher,
            'tax_ppn'            => (float) $v->tax_ppn,
            'total_before_tax'   => (float) $v->total_before_tax,
            'total_price'        => (float) $v->total_price,
            'tax_note'           => $v->tax_note,
            'is_winner'          => (bool) $v->is_winner,
            'items'              => $v->items->map(fn ($it) => [
                'id'                          => $it->id,
                'procurement_request_item_id' => $it->procurement_request_item_id ?? null,
                'item_name'                   => $it->product_name,
                'product_name'                => $it->product_name,
                'variant'                     => $it->variant,
                'sku'                         => $it->sku,
                'quantity'                    => (float) $it->quantity,
                'unit'                        => $it->unit ?? '',
                'unit_price'                  => (float) $it->unit_price,
                'subtotal'                    => (float) $it->subtotal,
                'stock_status'                => $it->stock_status,
            ])->toArray(),
        ])->toArray();

        $procurement['winner'] = $winner ? [
            'id'                 => $winner->id,
            'vendor_name'        => $winner->vendor_name,
            'marketplace'        => $winner->marketplace,
            'company_name'       => $winner->company_name,
            'payment_method'     => $winner->payment_method,
            'payment_bank'       => $winner->payment_bank,
            'estimated_delivery' => $winner->estimated_delivery,
            'subtotal'           => (float) $winner->subtotal,
            'shipping_cost'      => (float) $winner->shipping_cost,
            'discount_voucher'   => (float) $winner->discount_voucher,
            'tax_ppn'            => (float) $winner->tax_ppn,
            'total_before_tax'   => (float) $winner->total_before_tax,
            'total_price'        => (float) $winner->total_price,
            'tax_note'           => $winner->tax_note,
            'items'              => $winner->items->map(fn ($it) => [
                'product_name' => $it->product_name,
                'variant'      => $it->variant,
                'sku'          => $it->sku,
                'quantity'     => (float) $it->quantity,
                'unit'         => $it->unit ?? '',
                'unit_price'   => (float) $it->unit_price,
                'subtotal'     => (float) $it->subtotal,
                'stock_status' => $it->stock_status,
            ])->toArray(),
        ] : null;

        // PR Manual => semua lampiran; PR Consumable => hanya vendor pemenang.
        $attachmentsForPrint = $this->resolveAttachmentsForPrint($procurementRequest, $isManualPr);

        $procurement['attachments'] = $attachmentsForPrint->map(function ($att) use ($embedImages) {
            $arr = $att->toArray();
            $arr['vendor_id']          = $att->procurement_vendor_id ?? ($att->vendor_id ?? null);
            $arr['vendor_name']        = $att->vendor?->vendor_name ?? null;
            $arr['vendor_marketplace'] = $att->vendor?->marketplace ?? null;

            // Kelompok lembar lampiran berdasarkan tombol scan yang dipakai (shopee / monotaro / tokopedia / others).
            $mode = strtolower(trim((string) ($att->mode ?? '')));
            $hint = strtolower(implode(' ', [
                (string) ($att->vendor?->marketplace ?? ''),
                (string) ($att->vendor?->vendor_name ?? ''),
                (string) ($att->vendor?->company_name ?? ''),
                (string) ($att->original_name ?? ''),
                (string) ($att->notes ?? ''),
            ]));

            $arr['scan_source'] = match (true) {
                $mode === 'shopee'                          => 'shopee',
                $mode === 'monotaro'                        => 'monotaro',
                $mode === 'tokopedia'                       => 'tokopedia',
                in_array($mode, ['others', 'other'], true)  => str_contains($hint, 'tokopedia') ? 'tokopedia' : 'other',
                default                                     => '',
            };

            $arr['image_url'] = $this->resolveAttachmentPublicUrl($arr);
            $arr['data_uri']  = ($embedImages || empty($arr['image_url'])) ? $this->resolveAttachmentDataUri($arr) : null;
            return $arr;
        })->values()->toArray();

        $procurement['reason_choose_vendor'] = $this->generateReasonText($procurementRequest);

        foreach ([
            'is_final_ops_approved', 'is_final_fem_approved', 'is_final_coo_approved',
            'is_accounting_approved', 'is_cfo_approved', 'is_ceo_approved',
        ] as $flag) {
            $procurement[$flag] = (bool) ($procurementRequest->{$flag} ?? false);
        }

        $rawCustomSigs = $final?->custom_signatures
            ?? $final?->custom_signatures_json
            ?? $procurementRequest->custom_signatures
            ?? [];
        $customList = collect($this->decodeSignaturesField($rawCustomSigs));

        $findSigner = function (array $keywords) use ($customList): ?array {
            foreach ($customList as $row) {
                $role = strtolower((string) ($row['role'] ?? ''));
                foreach ($keywords as $kw) {
                    if ($kw !== '' && str_contains($role, $kw)) {
                        return $row;
                    }
                }
            }
            return null;
        };

        $opsRow = $findSigner(['ops', 'operational']);
        $cooRow = $findSigner(['coo']);

        $flexTopRow = $findSigner(['hrga', 'hr', 'ga']);
        if (!$flexTopRow) {
            $flexTopRow = $customList->first(function ($row) use ($opsRow, $cooRow) {
                $role = strtolower((string) ($row['role'] ?? ''));
                if (
                    str_contains($role, 'pic') ||
                    str_contains($role, 'accounting') ||
                    str_contains($role, 'cfo') ||
                    str_contains($role, 'ceo') ||
                    str_contains($role, 'president')
                ) {
                    return false;
                }
                $sameAsOps = $opsRow && ($row['role'] === $opsRow['role']) && ($row['name'] === $opsRow['name']);
                $sameAsCoo = $cooRow && ($row['role'] === $cooRow['role']) && ($row['name'] === $cooRow['name']);
                return !$sameAsOps && !$sameAsCoo;
            });
        }

        $accRow = $findSigner(['accounting']);
        $cfoRow = $findSigner(['cfo']);
        $ceoRow = $findSigner(['ceo', 'president']);

        $procurement['signatures'] = [
            [
                'role'     => 'Ops. MGR',
                'name'     => trim((string) ($opsRow['name'] ?? $final?->ops_mgr_name ?? $procurementRequest->ops_manager_name ?? '')),
                'approved' => $procurement['is_final_ops_approved'],
            ],
            [
                'role'     => 'COO',
                'name'     => trim((string) ($cooRow['name'] ?? $final?->coo_name ?? $procurementRequest->coo_name ?? '')),
                'approved' => $procurement['is_final_coo_approved'],
            ],
            [
                'role'     => trim((string) ($flexTopRow['role'] ?? 'HRGA')) ?: 'HRGA',
                'name'     => trim((string) ($flexTopRow['name'] ?? '')),
                'approved' => false,
            ],
        ];

        $procurement['bottom_signatures'] = [
            [
                'role'     => 'Accounting MGR',
                'name'     => trim((string) ($accRow['name'] ?? $final?->accounting_mgr_name ?? '')),
                'approved' => $procurement['is_accounting_approved'],
            ],
            [
                'role'     => 'CFO',
                'name'     => trim((string) ($cfoRow['name'] ?? $final?->cfo_name ?? '')),
                'approved' => $procurement['is_cfo_approved'],
            ],
            [
                'role'     => 'CEO',
                'name'     => trim((string) ($ceoRow['name'] ?? $final?->ceo_name ?? '')),
                'approved' => $procurement['is_ceo_approved'],
            ],
        ];

        $procurement['custom_signatures']  = $customList->all();
        $procurement['is_consumable']      = $isConsumablePr;
        $procurement['is_manual']          = $isManualPr;
        $procurement['source']             = $isConsumablePr ? 'consumable' : 'manual';
        $procurement['consumable_summary'] = $this->buildConsumableSummaryHistory($procurementRequest);

        return $procurement;
    }

    public function printFinal(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $procurementRequest->loadMissing('items');

        $procurement = $this->buildFinalPrViewData($procurementRequest, false);
        $final       = $this->resolveFinalComparisonRecord($procurementRequest);

        $isDraft1 = $this->isDraftNumber($procurementRequest->no);
        $isDraft2 = $this->isDraftNumber($final?->final_number);
        $isDraft  = $isDraft1 || $isDraft2;

        $pr1 = $this->mapToPrintData($procurementRequest);
        $pr1['is_draft'] = $isDraft1;

        return view('procurement.print-final', compact('procurement', 'pr1', 'isDraft', 'isDraft1', 'isDraft2'));
    }

    public function pdf(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->mapToPrintData($procurementRequest);
        $isDraft = $this->isDraftNumber($procurementRequest->no);

        $pdf = Pdf::loadView('procurement.pdf', compact('procurement', 'isDraft'))->setPaper('a4', 'portrait');
        $cleanNo = preg_replace('/[^A-Za-z0-9_\-]/', '-', $procurementRequest->no);
        $filename = 'PR-' . $cleanNo . '.pdf';
        $filePath = 'procurement_documents/' . date('Y/m') . '/' . $filename;
        $pdfContent = $pdf->output();

        try {
            Storage::disk('r2')->put($filePath, $pdfContent, 'public');
            return redirect()->away(Storage::disk('r2')->url($filePath));
        } catch (Throwable $e) {
            Log::warning('Gagal upload PDF PR ke R2: ' . $e->getMessage());
            return response($pdfContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }
    }

    public function pdfFinal(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->buildFinalPrViewData($procurementRequest, true);
        $final       = $this->resolveFinalComparisonRecord($procurementRequest);

        $isDraft1 = $this->isDraftNumber($procurementRequest->no);
        $isDraft2 = $this->isDraftNumber($final?->final_number);
        $isDraft  = $isDraft1 || $isDraft2;

        $pr1 = $this->mapToPrintData($procurementRequest);
        $pr1['is_draft'] = $isDraft1;

        $hasConsumable = !empty($procurement['is_consumable']);
        $fpdiAvailable = class_exists(\setasign\Fpdi\Fpdi::class);

        $tmpFiles   = [];
        $pdfContent = null;

        if ($hasConsumable && $fpdiAvailable) {
            $tmpTop    = tempnam(sys_get_temp_dir(), 'pr_p1_') . '.pdf';
            $tmpDaily  = tempnam(sys_get_temp_dir(), 'pr_ld_') . '.pdf';
            $tmpBottom = tempnam(sys_get_temp_dir(), 'pr_p2_') . '.pdf';
            $tmpMerged = tempnam(sys_get_temp_dir(), 'pr_mg_') . '.pdf';
            $tmpFiles  = [$tmpTop, $tmpDaily, $tmpBottom, $tmpMerged];

            try {
                $binTop = Pdf::loadView('procurement.pdf-final', [
                    'procurement' => $procurement, 'pr1' => $pr1,
                    'isDraft' => $isDraft, 'isDraft1' => $isDraft1, 'isDraft2' => $isDraft2,
                    'pdfSection' => 'portrait_before_daily',
                ])->setPaper('a4', 'portrait')->output();

                $binDaily = Pdf::loadView('procurement.pdf-final', [
                    'procurement' => $procurement, 'pr1' => $pr1,
                    'isDraft' => $isDraft, 'isDraft1' => $isDraft1, 'isDraft2' => $isDraft2,
                    'pdfSection' => 'daily_landscape',
                ])->setPaper('a4', 'landscape')->output();

                $binBottom = Pdf::loadView('procurement.pdf-final', [
                    'procurement' => $procurement, 'pr1' => $pr1,
                    'isDraft' => $isDraft, 'isDraft1' => $isDraft1, 'isDraft2' => $isDraft2,
                    'pdfSection' => 'portrait_after_daily',
                ])->setPaper('a4', 'portrait')->output();

                file_put_contents($tmpTop, $binTop);
                file_put_contents($tmpDaily, $binDaily);
                file_put_contents($tmpBottom, $binBottom);

                $fpdi = new \setasign\Fpdi\Fpdi();
                $appendPages = function (string $filePath, string $mode) use ($fpdi): int {
                    if (!is_file($filePath) || filesize($filePath) === 0) return 0;
                    $count = $fpdi->setSourceFile($filePath);
                    for ($i = 1; $i <= $count; $i++) {
                        $tplId = $fpdi->importPage($i);
                        $size  = $fpdi->getTemplateSize($tplId);
                        $w = (float) $size['width'];
                        $h = (float) $size['height'];
                        $fpdi->AddPage($mode, $mode === 'L' ? [max($w, $h), min($w, $h)] : [min($w, $h), max($w, $h)]);
                        $fpdi->useTemplate($tplId);
                    }
                    return $count;
                };

                $appendPages($tmpTop, 'P');
                $dailyPages = $appendPages($tmpDaily, 'L');
                $appendPages($tmpBottom, 'P');

                if ($dailyPages === 0) {
                    throw new \RuntimeException('Daily landscape PDF kosong.');
                }

                $fpdi->Output('F', $tmpMerged);
                $pdfContent = file_get_contents($tmpMerged);
            } catch (Throwable $e) {
                Log::error('pdfFinal FPDI merge gagal untuk PR #' . $procurementRequest->id . ': ' . $e->getMessage());
                if (app()->environment('local')) throw $e;
            } finally {
                foreach ($tmpFiles as $f) @unlink($f);
            }
        }

        if (!$pdfContent) {
            $pdfContent = Pdf::loadView('procurement.pdf-final', [
                'procurement' => $procurement, 'pr1' => $pr1,
                'isDraft' => $isDraft, 'isDraft1' => $isDraft1, 'isDraft2' => $isDraft2,
                'pdfSection' => 'all',
            ])->setPaper('a4', 'portrait')->output();
        }

        $cleanNo  = preg_replace('/[^A-Za-z0-9_\-]/', '-', $procurement['no'] ?? $procurementRequest->no);
        $filename = 'PR-FINAL-' . $cleanNo . '.pdf';
        $filePath = 'procurement_documents/' . date('Y/m') . '/' . $filename;

        try {
            Storage::disk('r2')->put($filePath, $pdfContent, 'public');
            return redirect()->away(Storage::disk('r2')->url($filePath));
        } catch (Throwable $e) {
            return response($pdfContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }
    }

    public function updateStatus(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You cannot process this PR.');
        }

        $validated = $request->validate([
            'status'       => 'required|in:approved,rejected,revision,pending,processed,ready_to_print,received,completed',
            'review_notes' => 'nullable|string|max:1000',
        ]);

        $targetStatus = $validated['status'];
        if ($targetStatus === 'approved' && !$this->isDraftNumber($procurementRequest->no)) {
            $targetStatus = 'ready_to_print';
        }

        $comparison = $this->resolveFinalComparisonRecord($procurementRequest);

        if ($comparison && in_array($targetStatus, ['ready_to_print', 'received', 'completed'], true)) {
            $comparison->update(['status' => $targetStatus, 'is_selected' => 1]);
            if ($procurementRequest->status === 'pending') {
                $procurementRequest->update(['status' => $targetStatus]);
            }
        } else {
            $procurementRequest->update([
                'status'       => $targetStatus,
                'review_notes' => $validated['review_notes'] ?? null,
            ]);
        }

        $this->sendWhatsAppNotification($procurementRequest, $targetStatus);
        return back()->with('success', 'Status updated successfully.');
    }

    private function sendWhatsAppNotification(ProcurementRequest $pr, string $newStatus): void
    {
        try {
            $user = $pr->user;
            if (!$user || empty($user->phone_number)) return;

            $wa   = new WhatsAppService();
            $prNo = $this->resolveFinalComparisonRecord($pr)?->final_number ?? $pr->no;

            $messages = [
                'approved'       => "Halo {$user->name}, PR Anda ({$prNo}) telah *disetujui* (menunggu nomor surat).",
                'ready_to_print' => "Halo {$user->name}, PR Anda ({$prNo}) sudah *siap dicetak*.",
                'rejected'       => "Halo {$user->name}, PR Anda ({$prNo}) telah *ditolak*. Catatan: {$pr->review_notes}",
                'revision'       => "Halo {$user->name}, PR Anda ({$prNo}) *perlu revisi*. Catatan: {$pr->review_notes}",
                'processed'      => "Halo {$user->name}, PR Anda ({$prNo}) telah *diproses*.",
                'received'       => "Halo {$user->name}, barang untuk PR ({$prNo}) telah *diterima*.",
                'completed'      => "Halo {$user->name}, PR Anda ({$prNo}) telah *selesai*.",
            ];

            if (!empty($messages[$newStatus])) {
                $wa->send($user->phone_number, $messages[$newStatus]);
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp notification failed for PR #' . $pr->id . ': ' . $e->getMessage());
        }
    }

    private function notifyAdminsNewPr(ProcurementRequest $pr): void
    {
        try {
            $wa = new WhatsAppService();
            $pemohon = $pr->request_by ?: (auth()->user()->name ?? 'Staff');
            $admins = User::role(['Super Admin', 'Admin'])->get();

            foreach ($admins as $admin) {
                if (!empty($admin->phone_number)) {
                    $pesan = "Halo *{$admin->name}*,\n\nAda pengajuan *PR Baru*:\nNo: `{$pr->no}`\nPemohon: {$pemohon}\nDivisi: " . ($pr->division ?? '-') . "\nDeskripsi: " . ($pr->description ?? '-');
                    $wa->send($admin->phone_number, $pesan);
                }
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify admins failed for PR #' . $pr->id . ': ' . $e->getMessage());
        }
    }

    private function generateReasonText(ProcurementRequest $procurementRequest): string
    {
        $final = $this->resolveFinalComparisonRecord($procurementRequest);
        if (!empty($final?->reason_choose_vendor)) return $final->reason_choose_vendor;

        $winner = $procurementRequest->winnerVendor;
        if (!$winner) return '—';

        $allVendors = $procurementRequest->vendors()->orderBy('total_price')->get();
        $winnerPrice = $winner->total_price;

        if ($allVendors->count() > 1) {
            $diff = $allVendors->max('total_price') - $winnerPrice;
            if ($diff > 0) {
                return "{$winner->vendor_name} was selected because it offers the most competitive price (Rp " . number_format($winnerPrice, 0, ',', '.') . "), saving Rp " . number_format($diff, 0, ',', '.') . " compared to the highest offer.";
            }
        }

        return "{$winner->vendor_name} was selected because it offers the best value for money.";
    }

    private function mapToPrintData(ProcurementRequest $model): array
    {
        $model->loadMissing('items', 'finalComparison');
        $final = $this->resolveFinalComparisonRecord($model);
        $itemCount = $model->items->count();
        $isMultiItem = $itemCount > 1;

        if ($isMultiItem) {
            $requiredSpec = '';
            $requiredSpecMode = 'table';
        } else {
            $requiredSpecMode = 'text';
            if (!empty(trim((string) $model->required_spec))) {
                $requiredSpec = $model->required_spec;
            } else {
                $lines = [];
                $item = $model->items->first();
                if ($item) {
                    if (!empty($item->item_name)) $lines[] = $item->item_name;
                    if (!empty($item->brand))     $lines[] = 'Brand : ' . $item->brand;
                    if (!empty($item->type))      $lines[] = 'Type : ' . $item->type;
                    if (!empty($item->model))     $lines[] = 'Model : ' . $item->model;
                    if (!empty($item->capacity))  $lines[] = 'Capacity : ' . $item->capacity;
                    if (!empty($item->specs)) {
                        $lines = array_merge($lines, array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $item->specs))));
                    }
                    if (!empty($item->item_requirement_note)) {
                        $lines[] = 'Reason : ' . trim((string) $item->item_requirement_note);
                    }
                }
                $requiredSpec = implode("\n", $lines);
            }
        }

        $printDate = $final?->request_date ?? $model->date;

        return [
            'no'                 => ltrim($model->no ?? '', '/'),
            'final_no'           => ltrim($final?->final_number ?? '', '/'),
            'date'               => optional($printDate)->format('d F Y'),
            'request_by'         => $model->request_by,
            'division'           => $model->division,
            'prepared_by'        => $model->prepared_by,
            'description'        => $model->description,
            'order_type'         => [
                'new_order'    => (bool) $model->is_new_order,
                'repeat_order' => (bool) $model->is_repeat_order,
                'goods'        => (bool) $model->is_goods,
                'services'     => (bool) $model->is_services,
            ],
            'background'         => $model->background,
            'purpose'            => $model->purpose,
            'required_spec'      => $requiredSpec,
            'required_spec_mode' => $requiredSpecMode,
            'purchase_items'     => $model->items->isNotEmpty()
                ? $model->items->map(fn ($item) => [
                    'item'        => $item->item_name,
                    'brand'       => $item->brand,
                    'type'        => $item->type,
                    'model'       => $item->model,
                    'capacity'    => $item->capacity,
                    'specs'       => $item->specs,
                    'requirement' => $item->item_requirement_note,
                    'quantity'    => $item->quantity,
                ])->toArray()
                : [[
                    'item'        => $model->item_name,
                    'brand'       => null,
                    'type'        => null,
                    'model'       => null,
                    'capacity'    => null,
                    'specs'       => null,
                    'requirement' => $model->item_requirement_note,
                    'quantity'    => $model->quantity,
                ]],
            'target_purchase'    => $model->target_purchase,
            'signatures'         => collect($model->resolvedSignatures())
                ->map(fn ($row) => ['role' => $row['role'], 'name' => $row['name'], 'approved' => false])
                ->all(),
        ];
    }
}