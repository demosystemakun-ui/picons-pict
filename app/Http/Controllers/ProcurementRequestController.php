<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\ProcurementRequest;
use App\Models\ConsumableRequest;
use App\Models\ProcurementComparison;
use App\Models\Signer;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\WhatsAppService;
use Throwable;

class ProcurementRequestController extends Controller
{
    private function signerOptions()
    {
        if (!class_exists(Signer::class) || !Schema::hasTable('signers')) {
            return collect();
        }

        return Signer::query()
            ->when(
                Schema::hasColumn('signers', 'is_active'),
                fn ($q) => $q->where('is_active', true)
            )
            ->orderBy('name')
            ->get();
    }

    private function userOptions()
    {
        return User::with('department')
            ->orderBy('name')
            ->get();
    }

    private function canAccessProcurement(ProcurementRequest $procurementRequest, User $user): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'Admin'])) {
            return true;
        }

        if ($user->hasRole('Admin Departemen')) {
            return (int) $procurementRequest->department_id === (int) $user->department_id;
        }

        if ((int) $procurementRequest->user_id === (int) $user->id) {
            return true;
        }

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
        $query = ProcurementRequest::latest();

        if ($user->hasAnyRole(['Super Admin', 'Admin'])) {
            // Lihat semua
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
                      ->whereIn('status', ['pending', 'approved', 'revision', 'processed']);
            } elseif ($request->stage === 'final') {
                $query->whereHas('finalComparison', function ($q) {
                    $q->whereIn('status', ['pending_review_final', 'pending_final_sign', 'final_approved', 'received', 'completed']);
                });
            }
        }

        $requests = $query->paginate(15)->appends($request->all());
        return view('procurement.index', compact('requests'));
    }

    public function create()
    {
        $suggestedNo = ProcurementRequest::generateNumber();
        $departments = Department::orderBy('name')->get();
        $signers     = $this->signerOptions();
        $users       = $this->userOptions();
        $prefill     = session('prefill_pr_data');

        return view('procurement.create', compact('suggestedNo', 'departments', 'signers', 'users', 'prefill'));
    }

    public function store(Request $request)
    {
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
        ];

        if ($isAdmin) {
            $rules['no'] = [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $cleanValue = trim((string) $value);
                    $existsInNo = ProcurementRequest::where('no', $cleanValue)->exists();
                    $existsInFinal = ProcurementComparison::where('final_number', $cleanValue)->exists();
                    if ($existsInNo || $existsInFinal) {
                        $fail('Nomor PR ini sudah digunakan.');
                    }
                },
            ];
        }

        $validated = $request->validate($rules);

        DB::beginTransaction();
        try {
            $orderType  = $request->input('order_type');
            $department = Department::findOrFail($validated['department_id']);
            $requester  = $this->resolveRequester($request);

            $validated['user_id'] = $requester['user_id'];
            $validated['request_by'] = $requester['request_by'];
            $validated['division'] = $department->name;
            $validated['is_new_order'] = ($orderType === 'new_order');
            $validated['is_repeat_order'] = ($orderType === 'repeat_order');
            $validated['is_goods'] = ($orderType === 'goods');
            $validated['is_services'] = ($orderType === 'services');
            $validated['status'] = 'pending';
            $validated['source'] = $request->has('consumable_request_ids') ? 'consumable' : 'manual';

            if ($isAdmin && !empty($validated['no'])) {
                $validated['no'] = trim((string) $validated['no']);
            } else {
                $validated['no'] = 'DRAFT-' . date('Ymd') . '-' . str_pad(ProcurementRequest::whereDate('created_at', today())->count() + 1, 3, '0', STR_PAD_LEFT);
            }

            $itemsData = $validated['items'] ?? [];
            if (empty($itemsData) && $request->filled('item_name')) {
                $itemsData[] = [
                    'item_name' => $request->input('item_name'),
                    'item_requirement_note' => $request->input('item_requirement_note'),
                    'quantity' => $request->input('quantity', 1),
                    'unit' => $request->input('unit', 'Pcs'),
                ];
            }

            $validated['item_name'] = count($itemsData) > 1 ? '(Multiple Items - View Details)' : ($itemsData[0]['item_name'] ?? '-');
            $validated['item_requirement_note'] = count($itemsData) > 1 ? '(Multiple Items - View Details)' : ($itemsData[0]['item_requirement_note'] ?? null);
            $validated['quantity'] = collect($itemsData)->sum('quantity');

            unset($validated['requester_user_id'], $validated['order_type'], $validated['items'], $validated['consumable_request_ids']);

            $procurementRequest = ProcurementRequest::create($validated);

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

            $this->notifyAdminsNewPr($procurementRequest);

            DB::commit();
            return redirect()->route('procurement.show', $procurementRequest)->with('success', 'Procurement Request created successfully.');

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

        $fullNumber = trim((string) $request->input('no_prefix')) . '/PR/' . trim((string) $request->input('no_suffix'));

        $request->validate([
            'no_prefix' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($fullNumber, $procurementRequest) {
                    $existsInNo = ProcurementRequest::where('no', $fullNumber)->where('id', '!=', $procurementRequest->id)->exists();
                    $existsInFinal = ProcurementComparison::where('final_number', $fullNumber)->exists();
                    if ($existsInNo || $existsInFinal) {
                        $fail('Nomor PR ini sudah digunakan.');
                    }
                },
            ],
        ], ['no_prefix.required' => 'Nomor urut PR wajib diisi.']);

        $procurementRequest->update(['no' => $fullNumber]);
        return back()->with('success', 'Nomor PR berhasil diperbarui menjadi ' . $fullNumber);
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
                    $existsInFinal = ProcurementComparison::where('final_number', $cleanValue)->exists();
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

            $validated['user_id'] = $requester['user_id'];
            $validated['request_by'] = $requester['request_by'];
            $validated['division'] = $department->name;
            $validated['is_new_order'] = ($orderType === 'new_order');
            $validated['is_repeat_order'] = ($orderType === 'repeat_order');
            $validated['is_goods'] = ($orderType === 'goods');
            $validated['is_services'] = ($orderType === 'services');

            if ($isAdmin && isset($validated['no'])) {
                $validated['no'] = trim((string) $validated['no']);
            } else {
                unset($validated['no']);
            }

            $items = $validated['items'];
            unset($validated['requester_user_id'], $validated['order_type'], $validated['items']);

            $validated['item_name'] = count($items) > 1 ? '(Multiple Items - See Attachment Details)' : $items[0]['item_name'];
            $validated['item_requirement_note'] = count($items) > 1 ? '(Multiple Items - See Attachment Details)' : ($items[0]['item_requirement_note'] ?? null);
            $validated['quantity'] = collect($items)->sum('quantity');

            $procurementRequest->update($validated);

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

            if (isset($validated['status']) && $validated['status'] === 'pending' && $procurementRequest->wasChanged('status')) {
                return redirect()->route('procurement.show', $procurementRequest)
                    ->with('success', 'PR berhasil diperbaiki dan diajukan ulang ke Admin untuk direview.');
            }

            return redirect()->route('procurement.show', $procurementRequest)->with('success', 'Procurement Request updated successfully.');

        } catch (Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Failed to update PR: ' . $e->getMessage());
        }
    }

    public function destroy(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You do not have access to delete this PR.');
        }

        foreach ($procurementRequest->items as $item) {
            if ($item->picture && Storage::disk('r2')->exists($item->picture)) {
                Storage::disk('r2')->delete($item->picture);
            }
        }
        $procurementRequest->items()->delete();
        $procurementRequest->delete();
        return redirect()->route('procurement.index')->with('success', 'Data deleted successfully.');
    }

    public function print(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->mapToPrintData($procurementRequest);
        $isDraft = $procurementRequest->status === 'pending';
        return view('procurement.print', compact('procurement', 'isDraft'));
    }

    private function resolveFinalComparisonRecord(ProcurementRequest $procurementRequest): ?ProcurementComparison
    {
        if ($procurementRequest->relationLoaded('finalComparison') && $procurementRequest->finalComparison) {
            return $procurementRequest->finalComparison;
        }

        $direct = $procurementRequest->finalComparison()->first();
        if ($direct) {
            return $direct;
        }

        return ProcurementComparison::where('procurement_request_id', $procurementRequest->id)
            ->orderByDesc('is_selected')
            ->orderByDesc('id')
            ->first();
    }

    private function resolveAttachmentPublicUrl(array $att): ?string
    {
        $path = $att['file_path'] ?? $att['path'] ?? $att['image_path'] ?? $att['url'] ?? null;
        if (!$path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('r2')->url(ltrim($path, '/'));
    }

    private function resolveAttachmentDataUri(array $att): ?string
    {
        $path = $att['file_path'] ?? $att['path'] ?? $att['image_path'] ?? $att['url'] ?? null;
        if (!$path) {
            return null;
        }

        try {
            if (!str_starts_with($path, 'http://') && !str_starts_with($path, 'https://')) {
                $disk = Storage::disk('r2');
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
            Log::warning('Gagal memuat gambar lampiran dari R2 untuk PDF Final PR: ' . $e->getMessage());
        }

        return null;
    }

    private function buildFinalPrViewData(ProcurementRequest $procurementRequest): array
    {
        $procurement = $this->mapToPrintData($procurementRequest);
        $procurementRequest->load('items', 'vendors.items', 'winnerVendor.items', 'finalComparison', 'attachments.vendor');

        $final  = $this->resolveFinalComparisonRecord($procurementRequest);
        $winner = $procurementRequest->winnerVendor;

        $procurement['no']          = ltrim((string) ($final?->final_number ?: $procurementRequest->no), '/');
        $procurement['pr_awal_no']  = ltrim((string) ($procurementRequest->no ?? ''), '/');
        $procurement['date']        = optional($final?->request_date ?? $procurementRequest->date)->format('d F Y');
        $procurement['request_by']  = $final?->request_by ?: $procurementRequest->request_by;
        $procurement['division']    = $final?->division ?: $procurementRequest->division;
        $procurement['prepared_by'] = $final?->prepared_by ?: $procurementRequest->prepared_by;
        $procurement['description'] = $final?->final_description ?: $procurementRequest->description;

        $procurement['budget_type']         = $final?->budget_type ?: ($procurementRequest->budget_type ?? '');
        $procurement['final_number']        = $final?->final_number ?? '';
        $procurement['accounting_mgr_name'] = $final?->accounting_mgr_name ?? '';
        $procurement['cfo_name']            = $final?->cfo_name ?? '';
        $procurement['ceo_name']            = $final?->ceo_name ?? '';

        // Daftar Master Item PR untuk tabel Lampiran Price Comparison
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
                'unit_price'   => (float) $it->unit_price,
                'subtotal'     => (float) $it->subtotal,
                'stock_status' => $it->stock_status,
            ])->toArray(),
        ] : null;

        $procurement['attachments'] = $procurementRequest->attachments->map(function ($att) {
            $arr = $att->toArray();
            $arr['data_uri']  = $this->resolveAttachmentDataUri($arr);
            $arr['image_url'] = $this->resolveAttachmentPublicUrl($arr);
            return $arr;
        })->toArray();

        $procurement['reason_choose_vendor'] = $this->generateReasonText($procurementRequest);

        $procurement['is_final_ops_approved']  = (bool) $procurementRequest->is_final_ops_approved;
        $procurement['is_final_fem_approved']  = (bool) $procurementRequest->is_final_fem_approved;
        $procurement['is_final_coo_approved']  = (bool) $procurementRequest->is_final_coo_approved;
        $procurement['is_accounting_approved'] = (bool) $procurementRequest->is_accounting_approved;
        $procurement['is_cfo_approved']        = (bool) $procurementRequest->is_cfo_approved;
        $procurement['is_ceo_approved']        = (bool) $procurementRequest->is_ceo_approved;

        $procurement['signatures'] = [
            ['role' => 'Ops. MGR', 'name' => $procurementRequest->ops_manager_name, 'approved' => (bool) $procurementRequest->is_final_ops_approved],
            ['role' => 'FEM. MGR', 'name' => $procurementRequest->fem_manager_name, 'approved' => (bool) $procurementRequest->is_final_fem_approved],
            ['role' => 'COO',      'name' => $procurementRequest->coo_name,         'approved' => (bool) $procurementRequest->is_final_coo_approved],
        ];

        $procurement['bottom_signatures'] = [
            ['role' => 'Accounting MGR', 'name' => $final?->accounting_mgr_name, 'approved' => (bool) $procurementRequest->is_accounting_approved],
            ['role' => 'CFO',            'name' => $final?->cfo_name,            'approved' => (bool) $procurementRequest->is_cfo_approved],
            ['role' => 'CEO',            'name' => $final?->ceo_name,            'approved' => (bool) $procurementRequest->is_ceo_approved],
        ];

        return $procurement;
    }

    public function printFinal(ProcurementRequest $procurementRequest)
    {
        $user = auth()->user();
        if (!$this->canAccessProcurement($procurementRequest, $user)) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->buildFinalPrViewData($procurementRequest);
        $final = $this->resolveFinalComparisonRecord($procurementRequest);

        if (!$user->hasAnyRole(['Super Admin', 'Admin'])) {
            $isDraft = true;
        } else {
            $statusPR2 = $final?->status;
            $isDraft = !in_array($statusPR2, ['final_approved', 'received', 'completed'], true);
        }

        return view('procurement.print-final', compact('procurement', 'isDraft'));
    }

    public function pdf(ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->mapToPrintData($procurementRequest);
        $isDraft = $procurementRequest->status === 'pending';

        $pdf = Pdf::loadView('procurement.pdf', compact('procurement', 'isDraft'))->setPaper('a4', 'portrait');
        $cleanNo = preg_replace('/[^A-Za-z0-9_\-]/', '-', $procurementRequest->no);
        $filename = 'PR-' . $cleanNo . '.pdf';
        $folder = 'procurement_documents/' . date('Y/m');
        $filePath = $folder . '/' . $filename;

        $pdfContent = $pdf->output();

        try {
            Storage::disk('r2')->put($filePath, $pdfContent, 'public');
            $pdfUrl = Storage::disk('r2')->url($filePath);

            return redirect()->away($pdfUrl);
        } catch (Throwable $e) {
            Log::warning('Gagal upload PDF PR ke Cloudflare R2, fallback ke stream langsung: ' . $e->getMessage(), [
                'procurement_id' => $procurementRequest->id,
                'path'           => $filePath,
            ]);

            return response($pdfContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }
    }

    public function pdfFinal(ProcurementRequest $procurementRequest)
    {
        $user = auth()->user();
        if (!$this->canAccessProcurement($procurementRequest, $user)) {
            abort(403, 'Unauthorized action.');
        }

        $procurement = $this->buildFinalPrViewData($procurementRequest);
        $final = $this->resolveFinalComparisonRecord($procurementRequest);

        if (!$user->hasAnyRole(['Super Admin', 'Admin'])) {
            $isDraft = true;
        } else {
            $statusPR2 = $final?->status;
            $isDraft = !in_array($statusPR2, ['final_approved', 'received', 'completed'], true);
        }

        $pdf = Pdf::loadView('procurement.pdf-final', compact('procurement', 'isDraft'))->setPaper('a4', 'portrait');

        $cleanNo = preg_replace('/[^A-Za-z0-9_\-]/', '-', $procurement['no'] ?? $procurementRequest->no);
        $filename = 'PR-FINAL-' . $cleanNo . '.pdf';
        $folder = 'procurement_documents/' . date('Y/m');
        $filePath = $folder . '/' . $filename;

        $pdfContent = $pdf->output();

        try {
            Storage::disk('r2')->put($filePath, $pdfContent, 'public');
            $pdfUrl = Storage::disk('r2')->url($filePath);

            return redirect()->away($pdfUrl);
        } catch (Throwable $e) {
            Log::warning('Gagal upload PDF Final PR ke Cloudflare R2, fallback ke stream langsung: ' . $e->getMessage(), [
                'procurement_id' => $procurementRequest->id,
                'path'           => $filePath,
            ]);

            return response($pdfContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }
    }

    public function validateSignature(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!$procurementRequest->winnerVendor) return back()->with('error', 'No winning vendor. Please select a vendor first.');
        if ($procurementRequest->status !== 'approved') return back()->with('error', 'Invalid PR status for validation. Current status: ' . $procurementRequest->status);
        $procurementRequest->update(['status' => 'processed']);

        $this->sendWhatsAppNotification($procurementRequest, 'processed');

        return redirect()->route('procurement.comparisons.index', $procurementRequest)->with('success', 'PR Awal validation successful. You can now create PR Final.');
    }

    public function validateFinalSignature(Request $request, ProcurementRequest $procurementRequest)
    {
        $comparison = $this->resolveFinalComparisonRecord($procurementRequest);

        $request->validate([
            'final_number' => [
                'nullable',
                'string',
                'max:100',
                function ($attribute, $value, $fail) use ($procurementRequest) {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }
                    $existsInFinal = ProcurementComparison::where('final_number', $value)
                        ->where('procurement_request_id', '!=', $procurementRequest->id)
                        ->exists();
                    $existsInNo = ProcurementRequest::where('no', $value)->exists();
                    if ($existsInFinal || $existsInNo) {
                        $fail('Nomor Final PR ini sudah digunakan.');
                    }
                },
            ],
        ]);

        if (!$comparison || $comparison->status !== 'pending_final_sign') {
            return back()->with('error', 'PR Final can only be validated after Format Review is approved.');
        }

        if (!$procurementRequest->winnerVendor) {
            return back()->with('error', 'No winning vendor. Please select a vendor first.');
        }

        $finalNumber = trim((string) ($request->input('final_number') ?: $comparison->final_number ?: ''));

        $updatePayload = [
            'status'      => 'final_approved',
            'is_selected' => 1,
        ];
        if ($finalNumber !== '') {
            $updatePayload['final_number'] = $finalNumber;
        }

        $comparison->update($updatePayload);

        $procurementRequest->update([
            'review_notes' => 'PR Final signed by Manager. Final Number: ' . ($comparison->final_number ?: '-'),
        ]);

        $this->sendWhatsAppNotification($procurementRequest, 'final_approved');

        return redirect()->route('procurement.pdf.final', $procurementRequest)->with('success', 'PR Final validated with number: ' . ($comparison->final_number ?: '-'));
    }

    public function updateSignatureStatus(Request $request, ProcurementRequest $procurementRequest)
    {
        $request->validate(['signature_field' => 'required|string|in:pic_name,ops_manager_name,fem_manager_name,coo_name']);
        $field = $request->input('signature_field');
        $columnMap = ['pic_name' => 'is_pic_approved', 'ops_manager_name' => 'is_ops_approved', 'fem_manager_name' => 'is_fem_approved', 'coo_name' => 'is_coo_approved'];
        if (!array_key_exists($field, $columnMap)) return response()->json(['error' => 'Invalid field'], 400);
        $statusColumn = $columnMap[$field];
        $procurementRequest->update([$statusColumn => !$procurementRequest->$statusColumn]);
        return response()->json(['success' => true, 'status' => $procurementRequest->$statusColumn]);
    }

    public function approveAllSignatures(Request $request, ProcurementRequest $procurementRequest)
    {
        $procurementRequest->update([
            'is_pic_approved' => true, 'is_ops_approved' => true, 'is_fem_approved' => true, 'is_coo_approved' => true,
        ]);
        return back()->with('success', 'Semua TTD berhasil divalidasi. Silakan lanjut ke Vendor Comparison untuk memilih pemenang.');
    }

    public function approveAllFinalSignatures(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!auth()->user()?->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can approve all final signatures.');
        }

        DB::beginTransaction();
        try {
            $procurementRequest->update([
                'is_final_ops_approved'  => true,
                'is_final_fem_approved'  => true,
                'is_final_coo_approved'  => true,
                'is_accounting_approved' => true,
                'is_cfo_approved'        => true,
                'is_ceo_approved'        => true,
            ]);

            $comparison = $this->resolveFinalComparisonRecord($procurementRequest);
            if ($comparison && $comparison->status === 'pending_review_final' && !empty($comparison->final_number)) {
                $comparison->update(['status' => 'pending_final_sign']);
            }

            DB::commit();

            return back()->with('success', 'Seluruh 6 TTD Final PR (Ops. MGR, FEM. MGR, COO, Accounting MGR, CFO, CEO) berhasil di-approve.');
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Approve All Final Signatures Error: ' . $e->getMessage());
            return back()->with('error', 'Gagal meng-approve 6 TTD Final PR: ' . $e->getMessage());
        }
    }

    public function updateStatus(Request $request, ProcurementRequest $procurementRequest)
    {
        if (!$this->canAccessProcurement($procurementRequest, auth()->user())) {
            abort(403, 'You cannot process this PR.');
        }

        $validated = $request->validate([
            'status' => 'required|in:approved,rejected,revision,pending,processed,final_approved,received,completed',
            'review_notes' => 'nullable|string|max:1000',
        ]);

        $comparison = $this->resolveFinalComparisonRecord($procurementRequest);

        if ($comparison) {
            $allowedTransitions = [
                'pending_review_final' => ['pending_final_sign'],
                'pending_final_sign'   => ['final_approved'],
                'final_approved'       => ['received'],
                'received'             => ['completed'],
            ];

            $currentStatus = $comparison->status;

            if (!in_array($validated['status'], $allowedTransitions[$currentStatus] ?? [], true)) {
                return back()->with('error', "Status PR Final tidak bisa diubah dari {$currentStatus} ke {$validated['status']}.");
            }

            $comparison->update(['status' => $validated['status'], 'is_selected' => 1]);
        } else {
            $allowedTransitions = [
                'pending'  => ['approved', 'rejected', 'revision'],
                'revision' => ['pending'],
                'approved' => ['processed'],
            ];

            $currentStatus = $procurementRequest->status;

            if (!in_array($validated['status'], $allowedTransitions[$currentStatus] ?? [], true)) {
                return back()->with('error', "Status PR Awal tidak bisa diubah dari {$currentStatus} ke {$validated['status']}.");
            }

            $procurementRequest->update([
                'status'       => $validated['status'],
                'review_notes' => $validated['review_notes'] ?? null,
            ]);
        }

        $this->sendWhatsAppNotification($procurementRequest, $validated['status']);

        $messages = [
            'approved'       => 'Request has been approved.',
            'rejected'       => 'Request has been rejected.',
            'revision'       => 'Request has been returned for revision.',
            'pending'        => 'Request status has been reset to pending.',
            'processed'      => 'PR Awal has been processed.',
            'final_approved' => 'PR Final has been validated.',
            'received'       => 'Goods or services have been received.',
            'completed'      => 'Procurement request has been completed.',
        ];

        return back()->with('success', $messages[$validated['status']] ?? 'Status updated successfully.');
    }

    private function sendWhatsAppNotification(ProcurementRequest $pr, string $newStatus): void
    {
        try {
            $user = $pr->user;
            if (!$user || empty($user->phone_number)) {
                return;
            }

            $wa   = new WhatsAppService();
            $prNo = $this->resolveFinalComparisonRecord($pr)?->final_number ?? $pr->no;

            $messages = [
                'approved'       => "Halo {$user->name}, PR Anda ({$prNo}) telah *disetujui* oleh Admin. Silakan ambil dokumen fisik di Admin.",
                'rejected'       => "Halo {$user->name}, PR Anda ({$prNo}) telah *ditolak*. Catatan: {$pr->review_notes}",
                'revision'       => "Halo {$user->name}, PR Anda ({$prNo}) *perlu revisi*. Catatan: {$pr->review_notes}",
                'processed'      => "Halo {$user->name}, PR Anda ({$prNo}) telah *diproses*. Lanjut ke tahap berikutnya.",
                'final_approved' => "Halo {$user->name}, PR Final Anda ({$prNo}) telah *divalidasi*. Silakan ambil dokumen fisik di Admin.",
                'received'       => "Halo {$user->name}, barang untuk PR ({$prNo}) telah *diterima* oleh Admin.",
                'completed'      => "Halo {$user->name}, PR Anda ({$prNo}) telah *selesai*.",
            ];

            $message = $messages[$newStatus] ?? null;
            if ($message) {
                $wa->send($user->phone_number, $message);
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp notification failed for PR #' . $pr->id . ': ' . $e->getMessage());
        }
    }

    private function notifyAdminsNewPr(ProcurementRequest $pr): void
    {
        try {
            $wa = new WhatsAppService();
            $prNo = $pr->no;
            $pemohon = $pr->request_by ?: (auth()->user()->name ?? 'Staff');

            $admins = \App\Models\User::role(['Super Admin', 'Admin'])->get();

            foreach ($admins as $admin) {
                if (!empty($admin->phone_number)) {
                    $pesan = "Halo *{$admin->name}*,\n\nAda pengajuan *PR Baru* yang perlu direview:\n\n";
                    $pesan .= "No: `{$prNo}`\n";
                    $pesan .= "Pemohon: {$pemohon}\n";
                    $pesan .= "Divisi: " . ($pr->division ?? '-') . "\n";
                    $pesan .= "Deskripsi: " . ($pr->description ?? '-') . "\n\n";
                    $pesan .= "Silakan cek sistem untuk melakukan persetujuan.";

                    $wa->send($admin->phone_number, $pesan);
                }
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify admins (New PR) failed for PR #' . $pr->id . ': ' . $e->getMessage());
        }
    }

    private function generateReasonText(ProcurementRequest $procurementRequest): string
    {
        $final = $this->resolveFinalComparisonRecord($procurementRequest);

        if (!empty($final?->reason_choose_vendor)) {
            return $final->reason_choose_vendor;
        }

        $winner = $procurementRequest->winnerVendor;
        if (!$winner) {
            return '—';
        }

        $allVendors = $procurementRequest->vendors()->orderBy('total_price')->get();
        $winnerPrice = $winner->total_price;

        if ($allVendors->count() > 1) {
            $maxPrice = $allVendors->max('total_price');
            $diff = $maxPrice - $winnerPrice;

            if ($diff > 0) {
                return "{$winner->vendor_name} was selected because it offers the most competitive price (Rp " . number_format($winnerPrice, 0, ',', '.') . "), saving Rp " . number_format($diff, 0, ',', '.') . " compared to the highest offer. It also meets all the required specifications.";
            }
        }

        return "{$winner->vendor_name} was selected because it offers the best value for money and meets all the required specifications for this procurement.";
    }

    private function mapToPrintData(ProcurementRequest $model): array
    {
        $model->loadMissing('items', 'finalComparison');
        $final = $this->resolveFinalComparisonRecord($model);
        $itemCount = $model->items->count();

        $isMultiItem = $itemCount > 1;

        if ($isMultiItem) {
            $requiredSpec     = '';
            $requiredSpecMode = 'table';
        } else {
            $requiredSpecMode = 'text';

            if (!empty(trim((string) $model->required_spec))) {
                $requiredSpec = $model->required_spec;
            } else {
                $lines = [];
                $item  = $model->items->first();

                if ($item) {
                    if (!empty($item->item_name)) $lines[] = $item->item_name;
                    if (!empty($item->brand))     $lines[] = 'Brand : ' . $item->brand;
                    if (!empty($item->type))      $lines[] = 'Type : ' . $item->type;
                    if (!empty($item->model))     $lines[] = 'Model : ' . $item->model;
                    if (!empty($item->capacity))  $lines[] = 'Capacity : ' . $item->capacity;

                    if (!empty($item->specs)) {
                        $specsLines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $item->specs)));
                        $lines = array_merge($lines, $specsLines);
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
            'no' => ltrim($final?->final_number ?? $model->no ?? '', '/'),
            'date' => optional($printDate)->format('d F Y'),
            'request_by' => $final?->request_by ?? $model->request_by,
            'division' => $final?->division ?? $model->division,
            'prepared_by' => $final?->prepared_by ?? $model->prepared_by,
            'description' => $final?->final_description ?? $model->description,
            'order_type' => [
                'new_order' => (bool) $model->is_new_order,
                'repeat_order' => (bool) $model->is_repeat_order,
                'goods' => (bool) $model->is_goods,
                'services' => (bool) $model->is_services,
            ],
            'background' => $model->background,
            'purpose' => $model->purpose,
            'required_spec' => $requiredSpec,
            'required_spec_mode' => $requiredSpecMode,

            'purchase_items' => $model->items->isNotEmpty()
                ? $model->items->map(fn ($item) => [
                    'item' => $item->item_name,
                    'brand' => $item->brand,
                    'type' => $item->type,
                    'model' => $item->model,
                    'capacity' => $item->capacity,
                    'specs' => $item->specs,
                    'requirement' => $item->item_requirement_note,
                    'quantity' => $item->quantity,
                ])->toArray()
                : [[
                    'item' => $model->item_name,
                    'brand' => null,
                    'type' => null,
                    'model' => null,
                    'capacity' => null,
                    'specs' => null,
                    'requirement' => $model->item_requirement_note,
                    'quantity' => $model->quantity,
                ]],

            'target_purchase' => $model->target_purchase,
            'signatures' => [
                ['role' => 'PIC', 'name' => $model->pic_name, 'approved' => (bool) $model->is_pic_approved],
                ['role' => 'Ops Manager', 'name' => $model->ops_manager_name, 'approved' => (bool) $model->is_ops_approved],
                ['role' => 'FEM Manager', 'name' => $model->fem_manager_name, 'approved' => (bool) $model->is_fem_approved],
                ['role' => 'COO', 'name' => $model->coo_name, 'approved' => (bool) $model->is_coo_approved],
            ],
        ];
    }
}