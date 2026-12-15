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

    private function isManualProcurementRequest(ProcurementRequest $procurementRequest): bool
    {
        if ($this->isFromConsumableRequest($procurementRequest)) {
            return false;
        }

        $source = strtolower(trim((string) ($procurementRequest->source ?? '')));
        $method = strtolower(trim((string) ($procurementRequest->procurement_method ?? '')));

        if (in_array($source, ['manual', 'manual_pr', 'pr_manual'], true)) {
            return true;
        }

        if (Schema::hasColumn($procurementRequest->getTable(), 'is_manual') && !empty($procurementRequest->is_manual)) {
            return true;
        }

        return $source === '' || in_array($method, ['po', 'cash_advance', 'reimbursement'], true);
    }

    private function detectVendorBucket(?string $nameOrMarketplace): string
    {
        $hay = strtolower(trim((string) $nameOrMarketplace));
        if ($hay === '') {
            return 'other';
        }
        if (str_contains($hay, 'shopee')) {
            return 'shopee';
        }
        if (str_contains($hay, 'monotaro')) {
            return 'monotaro';
        }
        return 'other';
    }

    private function resolveFinalComparisonRecord(ProcurementRequest $procurementRequest): ?ProcurementComparison
    {
        $procurementRequest->loadMissing('finalComparison');
        if ($procurementRequest->finalComparison) {
            return $procurementRequest->finalComparison;
        }

        return ProcurementComparison::where('procurement_request_id', $procurementRequest->id)
            ->orderByDesc('is_selected')
            ->orderByDesc('id')
            ->first();
    }

    private function buildAttachmentsPayload(ProcurementRequest $procurementRequest): array
    {
        $procurementRequest->loadMissing(['vendors', 'attachments']);

        $vendorBucketById = $procurementRequest->vendors
            ->mapWithKeys(function ($v) {
                $label = trim((string) (($v->company_name ?? '') ?: ($v->vendor_name ?? '') ?: ($v->marketplace ?? '')));
                return [(int) $v->id => $this->detectVendorBucket($label . ' ' . ($v->marketplace ?? ''))];
            })
            ->all();

        $attTable          = method_exists($procurementRequest, 'attachments')
            ? $procurementRequest->attachments()->getRelated()->getTable()
            : 'procurement_attachments';
        $hasTable          = Schema::hasTable($attTable);
        $hasScanSource     = $hasTable && Schema::hasColumn($attTable, 'scan_source');
        $hasVendorType     = $hasTable && Schema::hasColumn($attTable, 'vendor_type');
        $hasMarketplace    = $hasTable && Schema::hasColumn($attTable, 'marketplace');
        $hasPublicUrl      = $hasTable && Schema::hasColumn($attTable, 'public_url');
        $hasNotes          = $hasTable && Schema::hasColumn($attTable, 'notes');
        $hasSortOrder      = $hasTable && Schema::hasColumn($attTable, 'sort_order');
        $hasAttachmentType = $hasTable && Schema::hasColumn($attTable, 'attachment_type');
        $hasCategory       = $hasTable && Schema::hasColumn($attTable, 'category');

        return $procurementRequest->attachments->map(function ($att) use (
            $vendorBucketById,
            $hasScanSource,
            $hasVendorType,
            $hasMarketplace,
            $hasPublicUrl,
            $hasNotes,
            $hasSortOrder,
            $hasAttachmentType,
            $hasCategory
        ) {
            $vendorId = $att->procurement_vendor_id ?? $att->vendor_id ?? null;

            $explicitBucket = null;
            if ($hasScanSource && !empty($att->scan_source)) {
                $explicitBucket = $att->scan_source;
            } elseif ($hasVendorType && !empty($att->vendor_type)) {
                $explicitBucket = $att->vendor_type;
            } elseif ($hasMarketplace && !empty($att->marketplace)) {
                $explicitBucket = $att->marketplace;
            }

            $notesVal = $hasNotes ? ($att->notes ?? null) : null;
            $bucket   = $explicitBucket
                ?? ($vendorId && isset($vendorBucketById[(int) $vendorId]) ? $vendorBucketById[(int) $vendorId] : null)
                ?? $this->detectVendorBucket(($att->original_name ?? '') . ' ' . ($notesVal ?? ''));

            return [
                'id'                    => $att->id,
                'procurement_vendor_id' => $vendorId,
                'attachment_type'       => ($hasAttachmentType ? ($att->attachment_type ?? null) : null)
                    ?? ($hasCategory ? ($att->category ?? null) : null)
                    ?? 'invoice',
                'scan_source'           => $this->detectVendorBucket((string) $bucket),
                'marketplace'           => $hasMarketplace ? ($att->marketplace ?? null) : null,
                'original_name'         => $att->original_name ?? basename((string) ($att->file_path ?? '')),
                'file_path'             => $att->file_path ?? null,
                'public_url'            => $hasPublicUrl ? ($att->public_url ?? null) : null,
                'notes'                 => $notesVal,
                'created_at'            => $att->created_at,
                'sort_order'            => $hasSortOrder ? ($att->sort_order ?? 0) : 0,
            ];
        })->values()->all();
    }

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

        return collect([
            ['role' => 'Ops Manager', 'name' => $request->input('ops_manager_name'), 'sort_order' => 1],
            ['role' => 'FEM Manager', 'name' => $request->input('fem_manager_name'), 'sort_order' => 2],
            ['role' => 'COO',         'name' => $request->input('coo_name'),         'sort_order' => 3],
            ['role' => 'PIC',         'name' => $request->input('pic_name'),         'sort_order' => 4],
        ])
            ->filter(fn ($row) => trim((string) ($row['name'] ?? '')) !== '')
            ->values()
            ->map(fn ($row) => [
                'role'       => $row['role'],
                'name'       => trim((string) $row['name']),
                'sort_order' => $row['sort_order'],
                'enabled'    => true,
            ])
            ->all();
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

    private function buildFinalPrViewData(ProcurementRequest $procurementRequest): array
    {
        $procurementRequest->loadMissing(['items', 'vendors.items', 'winnerVendor', 'finalComparison', 'attachments']);

        $final        = $this->resolveFinalComparisonRecord($procurementRequest);
        $isConsumable = $this->isFromConsumableRequest($procurementRequest);
        $isManualPr   = $this->isManualProcurementRequest($procurementRequest);

        $vendors = $procurementRequest->vendors->map(function ($v) {
            $companyName = trim((string) ($v->company_name ?? ''));
            $vendorName  = trim((string) ($v->vendor_name ?? ''));
            $marketplace = trim((string) ($v->marketplace ?? ''));
            $isShopee    = $this->detectVendorBucket($companyName . ' ' . $vendorName . ' ' . $marketplace) === 'shopee';

            $rawPpn = (float) ($v->tax_ppn ?? 0);
            $ppn    = $isShopee ? 0.0 : $rawPpn;

            return [
                'id'               => $v->id,
                'company_name'     => $companyName,
                'vendor_name'      => $vendorName,
                'marketplace'      => $marketplace,
                'subtotal'         => (float) ($v->subtotal ?? 0),
                'total_before_tax' => (float) ($v->total_before_tax ?? 0),
                'shipping_cost'    => (float) ($v->shipping_cost ?? 0),
                'admin_fee'        => (float) ($v->admin_fee ?? 0),
                'discount_voucher' => (float) ($v->discount_voucher ?? 0),
                'tax_ppn'          => $ppn,
                'total_price'      => (float) ($v->total_price ?? 0),
                'is_selected'      => (bool) ($v->is_selected ?? false),
                'items'            => collect($v->items ?? [])->map(fn ($vi) => [
                    'procurement_request_item_id' => $vi->procurement_request_item_id ?? null,
                    'item_name'                     => $vi->item_name ?? '-',
                    'quantity'                      => $vi->quantity ?? 0,
                    'unit'                          => $vi->unit ?? '',
                    'subtotal'                      => $vi->subtotal ?? $vi->total_price ?? $vi->price ?? null,
                ])->values()->all(),
            ];
        })->values()->all();

        $winnerModel = $procurementRequest->winnerVendor
            ?? $procurementRequest->vendors->firstWhere('is_selected', true);

        $winner = null;
        if ($winnerModel) {
            $wComp   = trim((string) ($winnerModel->company_name ?? ''));
            $wVend   = trim((string) ($winnerModel->vendor_name ?? ''));
            $wMkt    = trim((string) ($winnerModel->marketplace ?? ''));
            $wShopee = $this->detectVendorBucket($wComp . ' ' . $wVend . ' ' . $wMkt) === 'shopee';

            $winner = [
                'id'           => $winnerModel->id,
                'company_name' => $wComp,
                'vendor_name'  => $wVend,
                'marketplace'  => $wMkt,
                'tax_ppn'      => $wShopee ? 0.0 : (float) ($winnerModel->tax_ppn ?? 0),
                'total_price'  => (float) ($winnerModel->total_price ?? 0),
            ];
        }

        $pr1 = [
            'no'                => $procurementRequest->no,
            'date'              => optional($procurementRequest->date)->format('d/m/Y') ?? (string) $procurementRequest->date,
            'request_by'        => $procurementRequest->request_by,
            'division'          => $procurementRequest->division,
            'prepared_by'       => $procurementRequest->prepared_by,
            'description'       => $procurementRequest->description,
            'budget_type'       => $procurementRequest->budget_type,
            'procurement_method'=> $procurementRequest->procurement_method,
            'background'        => $procurementRequest->background,
            'purpose'           => $procurementRequest->purpose,
            'required_spec'     => $procurementRequest->required_spec,
            'vendor_suggestion' => $procurementRequest->vendor_suggestion,
            'target_purchase'   => $procurementRequest->target_purchase,
            'is_new_order'      => (bool) $procurementRequest->is_new_order,
            'is_repeat_order'   => (bool) $procurementRequest->is_repeat_order,
            'is_goods'          => (bool) $procurementRequest->is_goods,
            'is_services'       => (bool) $procurementRequest->is_services,
            'custom_signatures' => $this->decodeSignaturesField($procurementRequest->custom_signatures ?? null),
            'is_ops_approved'   => (bool) ($procurementRequest->is_ops_approved ?? false),
            'is_fem_approved'   => (bool) ($procurementRequest->is_fem_approved ?? false),
            'is_coo_approved'   => (bool) ($procurementRequest->is_coo_approved ?? false),
            'items'             => $procurementRequest->items->map(fn ($it) => [
                'id'        => $it->id,
                'item_name' => $it->item_name,
                'brand'     => $it->brand,
                'type'      => $it->type,
                'model'     => $it->model,
                'capacity'  => $it->capacity,
                'specs'     => $it->specs,
                'quantity'  => $it->quantity,
                'unit'      => $it->unit,
            ])->values()->all(),
        ];

        $customSigs = $final
            ? $this->decodeSignaturesField($final->custom_signatures ?? $final->custom_signatures_json ?? null)
            : $this->decodeSignaturesField($procurementRequest->custom_signatures ?? null);

        $procurement = [
            'id'                     => $procurementRequest->id,
            'no'                     => $final?->final_number ?: $this->makeDraftNumber('PR2', $procurementRequest->id),
            'pr_awal_no'             => $procurementRequest->no,
            'date'                   => optional($final?->request_date ?? $procurementRequest->date)->format('d/m/Y') ?? '',
            'request_by'             => $final?->request_by ?: $procurementRequest->request_by,
            'division'               => $final?->division ?: $procurementRequest->division,
            'department_id'          => $procurementRequest->department_id,
            'prepared_by'            => $final?->prepared_by ?: $procurementRequest->prepared_by,
            'description'            => $final?->final_description ?: $procurementRequest->description,
            'budget_type'            => $final?->budget_type ?: $procurementRequest->budget_type,
            'reason_choose_vendor'   => $final?->reason_choose_vendor ?? $procurementRequest->reason_choose_vendor ?? '',
            'source'                 => $procurementRequest->source,
            'is_consumable'          => $isConsumable,
            'is_manual'              => $isManualPr,
            'input_mode'             => $isManualPr ? 'manual' : ($isConsumable ? 'consumable' : 'standard'),
            'custom_signatures'      => $customSigs,
            'is_final_ops_approved'  => (bool) ($procurementRequest->is_final_ops_approved ?? false),
            'is_final_fem_approved'  => (bool) ($procurementRequest->is_final_fem_approved ?? false),
            'is_final_hrga_approved' => (bool) ($procurementRequest->is_final_hrga_approved ?? false),
            'is_final_coo_approved'  => (bool) ($procurementRequest->is_final_coo_approved ?? false),
            'is_accounting_approved' => (bool) ($procurementRequest->is_accounting_approved ?? false),
            'is_cfo_approved'        => (bool) ($procurementRequest->is_cfo_approved ?? false),
            'is_ceo_approved'        => (bool) ($procurementRequest->is_ceo_approved ?? false),
            'vendors'                => $vendors,
            'winner'                 => $winner,
            'attachments'            => $this->buildAttachmentsPayload($procurementRequest),
            'consumable_summary'     => $this->buildConsumableSummaryHistory($procurementRequest),
            'items'                  => $procurementRequest->items->map(fn ($it) => [
                'id'                 => $it->id,
                'item_name'          => $it->item_name,
                'quantity'           => $it->quantity,
                'unit'               => $it->unit,
                'consumable_item_id' => $it->consumable_request_item_id ?? null,
            ])->values()->all(),
            'pr1'                    => $pr1,
        ];

        $isDraft1 = $this->isDraftNumber($procurementRequest->no);
        $isDraft2 = !$final || $this->isDraftNumber($final->final_number);

        return compact('procurement', 'pr1', 'isDraft1', 'isDraft2');
    }

    public function printFinal(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You do not have access to print this Final PR.');
        }

        return view('procurement.print-final', $this->buildFinalPrViewData($procurementRequest));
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

        $user        = auth()->user();
        $roleOrStage = strtolower(trim((string) ($validated['role'] ?? $validated['stage'] ?? '')));
        $prTable     = $procurementRequest->getTable();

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
                    if (str_contains($roleOrStage, $keyword) && Schema::hasColumn($prTable, $column)) {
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
                    if ($user->hasRole($roleName) && Schema::hasColumn($prTable, $column)) {
                        $updates[$column] = true;
                        break;
                    }
                }
            }

            $notes = $validated['notes'] ?? $validated['review_notes'] ?? null;
            if ($notes !== null && Schema::hasColumn($prTable, 'review_notes')) {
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

            if (method_exists($this, 'sendWhatsAppNotification')) {
                $this->sendWhatsAppNotification($procurementRequest, 'approved');
            }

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
            'create_mode'                      => 'nullable|in:single,bundle',
            'date'                             => 'required|date',
            'department_id'                    => 'required|exists:departments,id',
            'requester_user_id'                => 'nullable|exists:users,id',
            'request_by'                       => 'required_without:requester_user_id|nullable|string|max:255',
            'prepared_by'                      => 'required|string|max:255',
            'description'                      => 'required|string|max:255',
            'procurement_method'               => 'required|in:po,cash_advance,reimbursement',
            'order_type'                       => 'nullable|string|in:new_order,repeat_order,goods,services',
            'budget_type'                      => 'nullable|in:Budgeted,Non Budgeted',
            'background'                       => 'nullable|string',
            'purpose'                          => 'nullable|string',
            'required_spec'                    => 'nullable|string',
            'vendor_suggestion'                => 'nullable|string',
            'target_purchase'                  => 'nullable|string',
            'signatures'                       => 'nullable|array',
            'signatures.*.role'                => 'nullable|string|max:100',
            'signatures.*.name'                => 'nullable|string|max:255',
            'signatures.*.enabled'             => 'nullable|boolean',
            'custom_signatures'                => 'nullable|array',
            'custom_signatures.*.role'         => 'nullable|string|max:100',
            'custom_signatures.*.name'         => 'nullable|string|max:255',
            'custom_signatures_json'           => 'nullable|string',
            'pic_name'                         => 'nullable|string|max:255',
            'ops_manager_name'                 => 'nullable|string|max:255',
            'fem_manager_name'                 => 'nullable|string|max:255',
            'coo_name'                         => 'nullable|string|max:255',
            'items'                            => 'nullable|array',
            'items.*.item_name'                => 'required_with:items|string|max:255',
            'items.*.brand'                    => 'nullable|string|max:255',
            'items.*.type'                     => 'nullable|string|max:255',
            'items.*.model'                    => 'nullable|string|max:255',
            'items.*.capacity'                 => 'nullable|string|max:255',
            'items.*.specs'                    => 'nullable|string',
            'items.*.item_requirement_note'    => 'nullable|string',
            'items.*.quantity'                 => 'required_with:items|numeric|min:0.01',
            'items.*.unit'                     => 'nullable|string|max:50',
            'items.*.consumable_request_item_id' => 'nullable|integer',
            'items.*.department_id'            => 'nullable|integer',
            'consumable_request_ids'           => 'nullable|array',
            'consumable_request_ids.*'         => 'exists:consumable_requests,id',
        ]);

        $isBundle = ($request->input('create_mode') === 'bundle') || $request->boolean('with_final_pr');

        DB::beginTransaction();
        try {
            $orderType        = $request->input('order_type');
            $department       = Department::findOrFail($validated['department_id']);
            $requester        = $this->resolveRequester($request);
            $customSignatures = $this->normalizeCustomSignatures($request);
            $hasConsumableIds = $request->filled('consumable_request_ids');

            $validated['user_id']         = $requester['user_id'];
            $validated['request_by']      = $requester['request_by'];
            $validated['division']        = $department->name;
            $validated['is_new_order']    = ($orderType === 'new_order');
            $validated['is_repeat_order'] = ($orderType === 'repeat_order');
            $validated['is_goods']        = ($orderType === 'goods');
            $validated['is_services']     = ($orderType === 'services');
            $validated['status']          = 'pending';
            $validated['source']          = $hasConsumableIds ? 'consumable' : 'manual';
            $validated['no']              = 'DRAFT-PR1-' . now()->format('Ymd') . '-TMP';

            $prTable = (new ProcurementRequest())->getTable();
            if (Schema::hasColumn($prTable, 'custom_signatures')) {
                $validated['custom_signatures'] = $customSignatures;
            }
            if (Schema::hasColumn($prTable, 'is_manual')) {
                $validated['is_manual'] = !$hasConsumableIds;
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

            $validated['item_name']             = count($itemsData) > 1 ? '(Multiple Items - View Details)' : ($itemsData[0]['item_name'] ?? '-');
            $validated['item_requirement_note'] = count($itemsData) > 1 ? '(Multiple Items - View Details)' : ($itemsData[0]['item_requirement_note'] ?? null);
            $validated['quantity']              = collect($itemsData)->sum('quantity');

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

            if ($hasConsumableIds) {
                ConsumableRequest::whereIn('id', $request->consumable_request_ids)
                    ->update(['status' => 'converted', 'pr_generated_at' => now()]);
            }

            if ($isBundle) {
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

                $compTable = (new ProcurementComparison())->getTable();
                if (Schema::hasColumn($compTable, 'custom_signatures')) {
                    $finalData['custom_signatures'] = $customSignatures;
                } elseif (Schema::hasColumn($compTable, 'custom_signatures_json')) {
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
                            'unit'             => $item['unit'] ?? 'Pcs',
                            'price'            => 0,
                            'purpose'          => $item['item_requirement_note'] ?? $procurementRequest->description,
                        ]);
                    }
                }
            }

            if (method_exists($this, 'notifyAdminsNewPr')) {
                $this->notifyAdminsNewPr($procurementRequest);
            }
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
            $romawi    = $romawiMap[(int) date('n')] ?? '';
            $year      = date('Y');
            $suffix    = $divisionCode . '-' . $romawi . '-' . $year;
        }

        $fullNumber = $prefix . '/PR/' . $suffix;

        $request->validate([
            'no_prefix' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($fullNumber, $procurementRequest) {
                    $existsInNo    = ProcurementRequest::where('no', $fullNumber)->where('id', '!=', $procurementRequest->id)->exists();
                    $existsInFinal = ProcurementComparison::where('final_number', $fullNumber)->exists();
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

        $validated = $request->validate([
            'date'               => 'required|date',
            'department_id'      => 'required|exists:departments,id',
            'requester_user_id'  => 'nullable|exists:users,id',
            'request_by'         => 'nullable|string|max:255',
            'prepared_by'        => 'required|string|max:255',
            'description'        => 'required|string|max:255',
            'procurement_method' => 'required|in:po,cash_advance,reimbursement',
            'order_type'         => 'nullable|string|in:new_order,repeat_order,goods,services',
            'budget_type'        => 'nullable|in:Budgeted,Non Budgeted',
            'background'         => 'nullable|string',
            'purpose'            => 'nullable|string',
            'required_spec'      => 'nullable|string',
            'vendor_suggestion'  => 'nullable|string',
            'target_purchase'    => 'nullable|string',
            'items'              => 'nullable|array',
            'items.*.item_name'  => 'required_with:items|string|max:255',
            'items.*.quantity'   => 'required_with:items|numeric|min:0.01',
            'items.*.unit'       => 'nullable|string|max:50',
        ]);

        DB::beginTransaction();
        try {
            $department = Department::findOrFail($validated['department_id']);
            $requester  = $this->resolveRequester(
                $request,
                $procurementRequest->user_id ? (int) $procurementRequest->user_id : null,
                $procurementRequest->request_by
            );

            $orderType  = $request->input('order_type');
            $updateData = [
                'user_id'            => $requester['user_id'],
                'request_by'         => $requester['request_by'],
                'department_id'      => $department->id,
                'division'           => $department->name,
                'date'               => $validated['date'],
                'prepared_by'        => $validated['prepared_by'],
                'description'        => $validated['description'],
                'procurement_method' => $validated['procurement_method'],
                'budget_type'        => $validated['budget_type'] ?? $procurementRequest->budget_type,
                'background'         => $validated['background'] ?? null,
                'purpose'            => $validated['purpose'] ?? null,
                'required_spec'      => $validated['required_spec'] ?? null,
                'vendor_suggestion'  => $validated['vendor_suggestion'] ?? null,
                'target_purchase'    => $validated['target_purchase'] ?? null,
                'is_new_order'       => $orderType === 'new_order',
                'is_repeat_order'    => $orderType === 'repeat_order',
                'is_goods'           => $orderType === 'goods',
                'is_services'        => $orderType === 'services',
            ];

            if (Schema::hasColumn($procurementRequest->getTable(), 'custom_signatures')) {
                $sigs = $this->normalizeCustomSignatures($request);
                if (!empty($sigs)) {
                    $updateData['custom_signatures'] = $sigs;
                }
            }

            if ($procurementRequest->status === 'revision') {
                $updateData['status'] = 'pending';
            }

            $procurementRequest->update($updateData);

            if (is_array($validated['items'] ?? null)) {
                $procurementRequest->items()->delete();
                foreach ($validated['items'] as $item) {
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
                        'picture'                    => $item['existing_picture'] ?? null,
                    ]);
                }
            }

            DB::commit();
            return redirect()
                ->route('procurement.show', $procurementRequest)
                ->with('success', 'Procurement Request berhasil diperbarui.');
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Update PR Error #' . $procurementRequest->id . ': ' . $e->getMessage());
            return back()->withInput()->with('error', 'Gagal memperbarui PR: ' . $e->getMessage());
        }
    }
}
