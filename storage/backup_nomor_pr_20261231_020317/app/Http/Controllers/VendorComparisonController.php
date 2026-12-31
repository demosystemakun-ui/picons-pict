<?php

namespace App\Http\Controllers;

use App\Models\CashAdvance;
use App\Models\ProcurementComparison;
use App\Models\ProcurementComparisonAttachment;
use App\Models\ProcurementRequest;
use App\Models\ProcurementVendor;
use App\Models\User;
use App\Services\GeminiVisionService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class VendorComparisonController extends Controller
{
    public function __construct(
        private ?GeminiVisionService $ai = null
    ) {
        $this->ai = $this->ai ?? new GeminiVisionService();
    }

    private function isDraftNumber(?string $number): bool
    {
        $val = strtoupper(trim((string) $number));
        return $val === '' || str_starts_with($val, 'DRAFT-');
    }

    private function isConsumableProcurement(ProcurementRequest $procurement): bool
    {
        if (!empty($procurement->is_consumable) || !empty($procurement->consumable_request_id)) {
            return true;
        }

        $no = strtoupper(trim((string) ($procurement->no ?? '')));
        if ($no !== '' && (str_contains($no, 'CONS') || str_contains($no, 'CONSUMABLE'))) {
            return true;
        }

        $method = strtolower(trim((string) ($procurement->procurement_method ?? '')));
        return in_array($method, ['consumable', 'consumables'], true);
    }

    private function buildFullNumber(string $input, ProcurementRequest $procurement): string
    {
        $input = trim($input);
        if (str_contains($input, '/PR/')) {
            return $input;
        }

        $divisionCode = 'OPS/PICT';
        if (!empty($procurement->no) && !$this->isDraftNumber($procurement->no)) {
            $parts = explode('/PR/', $procurement->no);
            if (count($parts) === 2) {
                $suffixParts = explode('-', $parts[1]);
                if (!empty($suffixParts[0])) {
                    $divisionCode = $suffixParts[0];
                }
            }
        }

        $romawi = $this->getRomawi((int) date('n'));
        $year = date('Y');

        return $input . '/PR/' . $divisionCode . '-' . $romawi . '-' . $year;
    }

    private function makeDraftFinalNumber(ProcurementRequest $procurement): string
    {
        return sprintf('DRAFT-PR2-%s-%04d', now()->format('Ymd'), $procurement->id);
    }

    private function findFinalComparison(ProcurementRequest $procurement): ?ProcurementComparison
    {
        $selectedFinal = ProcurementComparison::where('procurement_request_id', $procurement->id)
            ->where('is_selected', 1)
            ->whereNotNull('final_number')
            ->orderByDesc('id')
            ->first();

        if ($selectedFinal) {
            return $selectedFinal;
        }

        if ($procurement->relationLoaded('finalComparison') && $procurement->finalComparison) {
            return $procurement->finalComparison;
        }

        $direct = $procurement->finalComparison()->first();
        if ($direct) {
            return $direct;
        }

        return ProcurementComparison::where('procurement_request_id', $procurement->id)
            ->orderByDesc('is_selected')
            ->orderByDesc('id')
            ->first();
    }

    public function index(ProcurementRequest $procurement)
    {
        $finalRecord   = $this->findFinalComparison($procurement);
        $currentStatus = $finalRecord?->status ?? $procurement->status;

        if ($procurement->status === 'rejected' && $currentStatus === 'rejected') {
            return redirect()
                ->route('procurement.show', ['procurementRequest' => $procurement->id])
                ->with('error', 'Procurement Request sudah ditolak.');
        }

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this vendor comparison.');

        $relations = ['vendors.items', 'winnerVendor', 'finalComparison'];
        if (method_exists($procurement, 'attachments')) {
            $relations[] = 'attachments';
        }
        if (method_exists($procurement, 'items')) {
            $relations[] = 'items';
        }

        $procurement->load($relations);

        return view('procurement.comparison.index', compact('procurement'));
    }

    public function printEvidence(ProcurementRequest $procurement)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this evidence.');

        $relations = ['vendors.items', 'winnerVendor', 'finalComparison'];
        if (method_exists($procurement, 'attachments')) {
            $relations[] = 'attachments';
        }
        if (method_exists($procurement, 'items')) {
            $relations[] = 'items';
        }

        $procurement->load($relations);

        return view('procurement.comparison.print-evidence', compact('procurement'));
    }

    public function globalIndex()
    {
        $user = auth()->user();

        $procurements = ProcurementRequest::whereHas('vendors')
            ->with(['vendors', 'winnerVendor', 'department', 'finalComparison'])
            ->when(!$user->hasAnyRole(['Super Admin', 'Admin']), function ($q) use ($user) {
                if ($user->hasRole('Admin Departemen')) {
                    $q->where('department_id', $user->department_id);
                } else {
                    $q->where('user_id', $user->id);
                }
            })
            ->latest()
            ->paginate(15);

        return view('procurement.comparison.global-index', compact('procurements'));
    }

    public function reorderEvidence(Request $request, ProcurementRequest $procurement)
{
    // pakai pengecekan izin yang sama seperti action printEvidence
    $data = $request->validate([
        'order'   => ['required', 'array', 'min:1'],
        'order.*' => ['integer'],
    ]);

    $validIds = $procurement->attachments()->pluck('id')->all();
    $ids = array_values(array_intersect($data['order'], $validIds));

    DB::transaction(function () use ($procurement, $ids) {
        foreach ($ids as $i => $id) {
            $procurement->attachments()->where('id', $id)->update(['sort_order' => $i + 1]);
        }
    });

    return response()->json(['ok' => true]);
}

    public function createFinalPr(ProcurementRequest $procurement)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if (!$procurement->winnerVendor) {
            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('error', 'Please select a winning vendor first.');
        }

        $finalRecord = $this->findFinalComparison($procurement);
        if (in_array($finalRecord?->status, ['final_approved', 'received', 'completed'], true) && $finalRecord?->final_number) {
            return redirect()
                ->route('procurement.pdf.final', ['procurementRequest' => $procurement->id])
                ->with('info', 'Final PR already exists and validated.');
        }

        $procurement->load(['winnerVendor.items', 'department']);

        $displayWinnerItems = $this->resolveDisplayWinnerItems($procurement);
        $suggestedFinalNumber = ($finalRecord?->final_number && !$this->isDraftNumber($finalRecord->final_number))
            ? $finalRecord->final_number
            : $this->makeDraftFinalNumber($procurement);
        $signerOptions  = $this->resolveSignerOptions($procurement);
        $isConsumablePr = $this->isConsumableProcurement($procurement);

        return view('procurement.comparison.create-final-pr', compact(
            'procurement',
            'suggestedFinalNumber',
            'displayWinnerItems',
            'signerOptions',
            'isConsumablePr'
        ));
    }

    public function decideFinalPr(Request $request, ProcurementRequest $procurement)
    {
        if (!auth()->user()?->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can revise or reject Final PR.');
        }

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        $validated = $request->validate([
            'decision'     => 'required|in:revision,rejected',
            'review_notes' => 'required|string|max:1000',
        ], [
            'review_notes.required' => 'Revision or rejection notes are required.',
        ]);

        $comparison = $this->findFinalComparison($procurement);

        DB::beginTransaction();
        try {
            if ($comparison) {
                $comparison->update(['status' => $validated['decision']]);
            }

            $procurement->update([
                'status'       => $validated['decision'],
                'review_notes' => $validated['review_notes'],
            ]);

            DB::commit();

            $label = $validated['decision'] === 'rejected'
                ? 'Final PR rejected.'
                : 'Final PR returned for revision.';

            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('success', $label);
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Decide Final PR Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
                'decision'       => $validated['decision'],
            ]);

            return back()->withInput()->with('error', 'Failed to process Final PR decision: ' . $e->getMessage());
        }
    }

    public function overrideSawCandidate(Request $request, ProcurementRequest $procurement, ProcurementVendor $vendor)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if ((int) $vendor->procurement_request_id !== (int) $procurement->id) {
            abort(404);
        }

        $validated = $request->validate([
            'batch_id'     => 'required|string',
            'group_key'    => 'required|string',
            'product_name' => 'required|string',
            'unit_price'   => 'required|numeric',
        ]);

        DB::beginTransaction();
        try {
            $rawNotes = (string) ($vendor->notes ?? '');
            $cleanNotes = trim((string) preg_replace('/<!--SAW_CANDIDATES:.*?-->/s', '', $rawNotes));

            $logs = [];
            if (preg_match('/<!--SAW_CANDIDATES:(.*?)-->/s', $rawNotes, $m)) {
                $decoded = json_decode($m[1], true);
                if (is_array($decoded)) {
                    $logs = $decoded;
                }
            }

            $promotedItem = null;
            foreach ($logs as &$row) {
                $sameBatch = (string) ($row['batch_id'] ?? '') === $validated['batch_id'];
                $sameGroup = (string) ($row['group_key'] ?? '') === $validated['group_key'];
                $sameName  = trim((string) ($row['product_name'] ?? '')) === trim($validated['product_name']);
                $samePrice = abs((float) ($row['unit_price'] ?? 0) - (float) $validated['unit_price']) < 0.01;

                if ($sameBatch && $sameGroup && $sameName && $samePrice && empty($row['is_recommended'])) {
                    $row['is_recommended'] = true;
                    $row['group_key']      = 'manual_override_' . substr(md5($validated['product_name'] . uniqid()), 0, 8);
                    $row['category_label'] = 'Manually Approved: ' . $validated['product_name'];
                    $promotedItem = $row;
                    break;
                }
            }
            unset($row);

            if (!$promotedItem) {
                DB::rollBack();
                return back()->with('error', 'Candidate item not found or has already been approved.');
            }

            $qty       = max((float) ($promotedItem['quantity'] ?? 1), 1.0);
            $unitPrice = (float) ($promotedItem['unit_price'] ?? 0);
            $subtotal  = (float) ($promotedItem['subtotal'] ?? ($qty * $unitPrice));

            $existingItem = $vendor->items()
                ->whereRaw('LOWER(TRIM(product_name)) = ?', [strtolower(trim($promotedItem['product_name']))])
                ->first();

            if ($existingItem) {
                $existingItem->update([
                    'quantity' => $existingItem->quantity + $qty,
                    'subtotal' => $existingItem->subtotal + $subtotal,
                ]);
            } else {
                $vendor->items()->create([
                    'product_name' => $promotedItem['product_name'],
                    'variant'      => $promotedItem['variant'] ?? null,
                    'quantity'     => $qty,
                    'unit_price'   => $unitPrice,
                    'subtotal'     => $subtotal,
                    'sort_order'   => $vendor->items()->count() + 1,
                ]);
            }

            $newSubtotal       = (float) $vendor->items()->sum('subtotal');
            $newTotalBeforeTax = $newSubtotal + (float) $vendor->shipping_cost - (float) $vendor->discount_voucher;
            $newTotalPrice     = max($newTotalBeforeTax + (float) $vendor->tax_ppn, 0.0);

            $marker = '<!--SAW_CANDIDATES:' . json_encode($logs, JSON_UNESCAPED_UNICODE) . '-->';
            $updatedNotes = $cleanNotes !== '' ? ($cleanNotes . "\n" . $marker) : $marker;

            $vendor->update([
                'subtotal'         => $newSubtotal,
                'total_before_tax' => $newTotalBeforeTax,
                'total_price'      => $newTotalPrice,
                'notes'            => $updatedNotes,
            ]);

            $this->autoPickWinner($procurement);
            $this->syncAttachmentsWithSawWinners($procurement);

            DB::commit();

            return back()->with('success', 'Item "' . $promotedItem['product_name'] . '" berhasil diloloskan ke daftar barang vendor.');
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Override SAW Candidate Error: ' . $e->getMessage());
            return back()->with('error', 'Gagal meloloskan item: ' . $e->getMessage());
        }
    }

    private function resolveDisplayWinnerItems(ProcurementRequest $procurement): Collection
    {
        $winner = $procurement->winnerVendor;
        if ($winner && $winner->items && $winner->items->count() > 0) {
            return $winner->items;
        }

        if ($winner) {
            $subtotalVal = (float) ($winner->subtotal ?? 0);
            $amount = $subtotalVal > 0 ? $subtotalVal : (float) ($winner->total_price ?? 0);
            if ($amount > 0) {
                return collect([(object) [
                    'product_name' => $winner->vendor_name ?: ($procurement->description ?: 'Pembelian Manual'),
                    'variant'      => $winner->marketplace ?: 'Input Manual / Toko',
                    'quantity'     => 1,
                    'unit_price'   => $amount,
                    'subtotal'     => $amount,
                ]]);
            }
        }

        return collect();
    }

    private function resolveSignerOptions(ProcurementRequest $procurement): array
    {
        $names = collect();

        if (class_exists(\App\Models\Signer::class) && Schema::hasTable('signers')) {
            $query = \App\Models\Signer::query();
            if (Schema::hasColumn('signers', 'is_active')) {
                $query->where('is_active', true);
            }
            $nameCol = Schema::hasColumn('signers', 'name')
                ? 'name'
                : (Schema::hasColumn('signers', 'signer_name') ? 'signer_name' : null);

            if ($nameCol) {
                $names = $names->merge($query->orderBy($nameCol)->pluck($nameCol));
            }
        } elseif (Schema::hasTable('signers')) {
            $nameCol = Schema::hasColumn('signers', 'name')
                ? 'name'
                : (Schema::hasColumn('signers', 'signer_name') ? 'signer_name' : null);

            if ($nameCol) {
                $names = $names->merge(DB::table('signers')->whereNotNull($nameCol)->orderBy($nameCol)->pluck($nameCol));
            }
        }

        if (Schema::hasTable('procurement_comparisons')) {
            foreach (['accounting_mgr_name', 'cfo_name', 'ceo_name'] as $col) {
                if (Schema::hasColumn('procurement_comparisons', $col)) {
                    $names = $names->merge(
                        ProcurementComparison::query()->whereNotNull($col)->pluck($col)
                    );
                }
            }
        }

        return $names
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function generateFinalNumber(ProcurementRequest $procurement): string
    {
        $bulanRomawi = $this->getRomawi((int) date('n'));
        $tahun       = date('Y');

        $rawCode = $procurement->no
            ? preg_replace('/^[0-9]+\/PR\//', '', trim((string) $procurement->no))
            : 'OPS/PICT';

        $prCode = preg_replace('/(?:-(?:I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII)-\d{4})+$/i', '', (string) $rawCode);
        $prCode = trim((string) $prCode, " -\t\n\r\0\x0B") ?: 'OPS/PICT';

        $lastFinal = ProcurementComparison::whereNotNull('final_number')
            ->where('final_number', 'like', "%/PR/{$prCode}-%")
            ->orderBy('id', 'desc')
            ->first();

        if ($lastFinal && $lastFinal->final_number && !$this->isDraftNumber($lastFinal->final_number)) {
            $lastNumber = (int) substr(trim((string) $lastFinal->final_number), 0, 2);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        $formattedNumber = str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);

        return $formattedNumber . '/PR/' . $prCode . '-' . $bulanRomawi . '-' . $tahun;
    }

    public function storeFinalPr(Request $request, ProcurementRequest $procurement)
    {
        $user    = auth()->user();
        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if (!$procurement->winnerVendor) {
            return back()->with('error', 'Winning vendor is missing. Please select winner again.');
        }

        $validated = $request->validate([
            'budget_type'          => 'required|in:Budgeted,Non Budgeted',
            'final_description'    => 'required|string|max:255',
            'reason_choose_vendor' => 'nullable|string|max:2000',
            'request_date'         => 'required|date',
            'request_by'           => 'required|string|max:255',
            'division'             => 'required|string|max:255',
            'prepared_by'          => 'required|string|max:255',
            'ops_mgr_name'         => 'nullable|string|max:255',
            'fem_mgr_name'         => 'nullable|string|max:255',
            'coo_name'             => 'nullable|string|max:255',
            'accounting_mgr_name'  => 'nullable|string|max:255',
            'cfo_name'             => 'nullable|string|max:255',
            'ceo_name'             => 'nullable|string|max:255',
            'final_number'         => 'nullable|string|max:100',
        ]);

        $procurement->load(['winnerVendor.items', 'department']);

        DB::beginTransaction();
        try {
            $procurement->update(['review_notes' => null]);

            ProcurementComparison::where('procurement_request_id', $procurement->id)
                ->update(['is_selected' => 0]);

            $finalData = ProcurementComparison::firstOrNew([
                'procurement_request_id' => $procurement->id,
                'vendor_name'            => $procurement->winnerVendor->vendor_name,
            ]);

            $inputNumber = trim((string) ($validated['final_number'] ?? ''));
            if ($isAdmin && $inputNumber !== '') {
                $existsInFinal = ProcurementComparison::where('final_number', $inputNumber)
                    ->where('procurement_request_id', '!=', $procurement->id)
                    ->exists();
                $existsInNo = ProcurementRequest::where('no', $inputNumber)->exists();

                if ($existsInFinal || $existsInNo) {
                    DB::rollBack();
                    return back()->withInput()->with('error', 'Nomor Final PR ini sudah digunakan.');
                }
                $resolvedNumber = $inputNumber;
            } else {
                $resolvedNumber = ($finalData->final_number && !$this->isDraftNumber($finalData->final_number))
                    ? $finalData->final_number
                    : $this->makeDraftFinalNumber($procurement);
            }

            $fillData = [
                'request_date'         => $validated['request_date'],
                'request_by'           => $validated['request_by'],
                'division'             => $validated['division'],
                'prepared_by'          => $validated['prepared_by'],
                'final_description'    => $validated['final_description'],
                'total_price'          => $procurement->winnerVendor->total_price,
                'budget_type'          => $validated['budget_type'],
                'reason_choose_vendor' => $validated['reason_choose_vendor'] ?? null,
                'ops_mgr_name'         => $validated['ops_mgr_name'] ?? null,
                'fem_mgr_name'         => $validated['fem_mgr_name'] ?? null,
                'coo_name'             => $validated['coo_name'] ?? null,
                'accounting_mgr_name'  => $validated['accounting_mgr_name'] ?? null,
                'cfo_name'             => $validated['cfo_name'] ?? null,
                'ceo_name'             => $validated['ceo_name'] ?? null,
                'final_number'         => $resolvedNumber,
                'is_selected'          => 1,
                'status'               => $this->isDraftNumber($resolvedNumber) ? 'draft' : 'ready_to_print',
            ];

            if (Schema::hasColumn('procurement_comparisons', 'custom_signatures')) {
                $rawJson = $request->input('custom_signatures_json');

                if (is_string($rawJson) && trim($rawJson) !== '') {
                    $decoded = json_decode($rawJson, true);
                    $fillData['custom_signatures'] = is_array($decoded) ? $decoded : [];
                } elseif (is_array($request->input('custom_signatures'))) {
                    $fillData['custom_signatures'] = $request->input('custom_signatures');
                } else {
                    $fillData['custom_signatures'] = [];
                }
            }

            $finalData->fill($fillData);
            $finalData->save();

            if ($procurement->procurement_method === 'cash_advance') {
                $existingCa = CashAdvance::where('procurement_request_id', $procurement->id)->first();

                if (!$existingCa) {
                    $ca = CashAdvance::create([
                        'procurement_request_id' => $procurement->id,
                        'number'                 => 'DRAFT-CA-' . date('Ymd') . '-' . $procurement->id,
                        'request_date'           => now(),
                        'requested_by'           => $validated['request_by'],
                        'department'             => $procurement->department->name ?? '-',
                        'cost_department'        => $procurement->department->name ?? '-',
                        'status'                 => 'pending',
                        'notes'                  => 'Automatically created from PR: ' . $finalData->final_number,
                    ]);

                    $caSourceItems = $this->resolveDisplayWinnerItems($procurement);
                    foreach ($caSourceItems as $item) {
                        $ca->items()->create([
                            'item_description' => $item->product_name ?? $item->item_name ?? '-',
                            'qty'              => $item->quantity ?? $item->qty ?? 1,
                            'unit'             => 'Pcs',
                            'price'            => $item->unit_price ?? $item->price ?? 0,
                        ]);
                    }
                }
            }

            $this->notifyAdminsFinalPrCreated($procurement, $finalData);
            $this->notifyUserFinalPrCreated($procurement, $finalData);

            DB::commit();

            $isDraft = $this->isDraftNumber($finalData->final_number);

            return redirect()
                ->route('procurement.comparisons.global')
                ->with('success', $isDraft
                    ? "Draft PR 2 saved: {$finalData->final_number}. Admin can enter the official number using the “Set No. Fix PR” button."
                    : "PR 2 saved ({$finalData->final_number}) and ready to print.")
                ->with('highlight_procurement_id', $procurement->id);
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Store Final PR Error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Failed to save Final PR: ' . $e->getMessage());
        }
    }

    private function notifyAdminsFinalPrCreated(ProcurementRequest $procurement, $finalData): void
    {
        try {
            $wa = new WhatsAppService();
            $prNo = $finalData->final_number ?? $procurement->no;

            $admins = User::role(['Super Admin', 'Admin'])->get();

            foreach ($admins as $admin) {
                if (!empty($admin->phone_number)) {
                    $wa->send(
                        $admin->phone_number,
                        "Halo {$admin->name}, ada *PR Final baru*:\n\nNo: {$prNo}\nDept: " . ($procurement->division ?? '-') . "\nTotal: Rp " . number_format((float) $finalData->total_price, 0, ',', '.') . "\n\nSilakan cek di sistem."
                    );
                }
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify admins failed for PR #' . $procurement->id . ': ' . $e->getMessage());
        }
    }

    private function notifyUserFinalPrCreated(ProcurementRequest $procurement, $finalData): void
    {
        try {
            $user = $procurement->user;
            if (!$user || empty($user->phone_number)) {
                return;
            }

            $wa = new WhatsAppService();
            $prNo = $finalData->final_number ?? $procurement->no;

            $pesan = "Halo *{$user->name}*,\n\n";
            $pesan .= "PR Final untuk pengajuan Anda telah dibuat.\n\n";
            $pesan .= "No PR Final: `{$prNo}`\n";
            $pesan .= "Status: *" . ($this->isDraftNumber($prNo) ? 'Draft' : 'Siap Cetak') . "*";

            $wa->send($user->phone_number, $pesan);
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify user (Final PR) failed for PR #' . $procurement->id . ': ' . $e->getMessage());
        }
    }

    public function updateFinalNumber(Request $request, ProcurementRequest $procurement)
    {
        if (!auth()->user()?->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can edit the Final PR Number.');
        }

        $prefix = trim((string) $request->input('no_prefix'));
        $suffix = trim((string) $request->input('no_suffix'));

        $fullNumber = ($suffix === '' && $prefix !== '')
            ? $this->buildFullNumber($prefix, $procurement)
            : $prefix . '/PR/' . $suffix;

        $request->validate([
            'no_prefix' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($fullNumber, $procurement) {
                    $existsInNo = ProcurementRequest::where('no', $fullNumber)
                        ->where('id', '!=', $procurement->id)
                        ->exists();
                    $existsInFinal = ProcurementComparison::where('final_number', $fullNumber)
                        ->where('procurement_request_id', '!=', $procurement->id)
                        ->exists();

                    if ($existsInNo || $existsInFinal) {
                        $fail('Nomor PR ini sudah digunakan.');
                    }
                },
            ],
        ], [
            'no_prefix.required' => 'Nomor urut PR wajib diisi.',
        ]);

        ProcurementComparison::where('procurement_request_id', $procurement->id)
            ->update(['is_selected' => 0]);

        $comparison = $this->findFinalComparison($procurement);

        if ($comparison) {
            $comparison->update([
                'final_number' => $fullNumber,
                'is_selected'  => 1,
                'status'       => 'ready_to_print',
            ]);
        } else {
            ProcurementComparison::create([
                'procurement_request_id' => $procurement->id,
                'vendor_name'            => $procurement->winnerVendor->vendor_name ?? '-',
                'total_price'            => $procurement->winnerVendor->total_price ?? 0,
                'final_number'           => $fullNumber,
                'is_selected'            => 1,
                'status'                 => 'ready_to_print',
            ]);
        }

        return back()->with('success', 'Nomor Final PR berhasil diperbarui menjadi ' . $fullNumber);
    }

    public function approveFinalFormat(ProcurementRequest $procurement)
    {
        if (!auth()->user()?->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can approve Final PR format.');
        }

        $comparison = $this->findFinalComparison($procurement);
        $finalNumber = trim((string) ($comparison?->final_number ?? ''));

        if (!$comparison || $this->isDraftNumber($finalNumber)) {
            return back()->with('error', 'Nomor Final PR resmi belum diisi.');
        }

        $comparison->update([
            'final_number' => $finalNumber,
            'is_selected'  => 1,
            'status'       => 'final_approved',
        ]);

        return back()->with('success', 'Final PR divalidasi (Final Approved). Siap diproses ke PO.');
    }

    public function setFixNumbers(Request $request, ProcurementRequest $procurement)
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'Admin']), 403, 'Hanya Admin yang dapat mengisi nomor fix.');

        $data = $request->validate([
            'pr1_number'   => ['required', 'string', 'max:100', 'not_regex:/^\s*DRAFT-/i', 'different:final_number'],
            'final_number' => ['required', 'string', 'max:100', 'not_regex:/^\s*DRAFT-/i'],
        ], [
            'pr1_number.not_regex'   => 'Nomor resmi PR 1 tidak boleh berawalan DRAFT-.',
            'final_number.not_regex' => 'Nomor resmi PR 2 tidak boleh berawalan DRAFT-.',
            'pr1_number.different'   => 'Nomor PR 1 dan PR 2 tidak boleh sama.',
        ]);

        $pr1 = $this->buildFullNumber($data['pr1_number'], $procurement);
        $pr2 = $this->buildFullNumber($data['final_number'], $procurement);

        try {
            DB::transaction(function () use ($procurement, $pr1, $pr2) {
                $p   = ProcurementRequest::whereKey($procurement->id)->lockForUpdate()->firstOrFail();
                $cmp = $this->findFinalComparison($p);

                if (!$cmp) {
                    throw new \RuntimeException('Final PR (PR 2) belum dibuat. Simpan draft Final PR terlebih dahulu.');
                }

                $used = fn (string $no) =>
                    ProcurementRequest::where('no', $no)->where('id', '!=', $p->id)->exists()
                    || ProcurementComparison::where('final_number', $no)->where('id', '!=', $cmp->id)->exists();

                $errors = [];
                if ($used($pr1)) $errors['pr1_number']   = 'Nomor PR 1 sudah digunakan.';
                if ($used($pr2)) $errors['final_number'] = 'Nomor PR 2 sudah digunakan.';
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }

                $p->update([
                    'no'     => $pr1,
                    'status' => $p->status === 'approved' ? 'ready_to_print' : $p->status,
                ]);

                ProcurementComparison::where('procurement_request_id', $p->id)
                    ->where('id', '!=', $cmp->id)
                    ->update(['is_selected' => 0]);

                $cmp->update([
                    'final_number' => $pr2,
                    'is_selected'  => 1,
                    'status'       => $cmp->status === 'draft' ? 'ready_to_print' : $cmp->status,
                ]);
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()
            ->with('success', "Nomor fix tersimpan: PR 1 = {$pr1} · PR 2 = {$pr2}")
            ->with('highlight_procurement_id', $procurement->id);
    }

    public function scanShopee(Request $request, ProcurementRequest $procurement)
    {
        return $this->processScan($request, $procurement, 'shopee');
    }

    public function scanMonotaro(Request $request, ProcurementRequest $procurement)
    {
        return $this->processScan($request, $procurement, 'monotaro');
    }

    public function scanOthers(Request $request, ProcurementRequest $procurement)
    {
        return $this->processScan($request, $procurement, 'others');
    }

    public function scanImage(Request $request, ProcurementRequest $procurement)
    {
        return $this->processScan($request, $procurement, 'auto');
    }

       private function processScan(Request $request, ProcurementRequest $procurement, string $mode = 'others')
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        $requestedMode = strtolower(trim((string) $request->input('scan_mode', $mode)));
        if (in_array($requestedMode, ['shopee', 'tokopedia'], true)) {
            $mode = $requestedMode;
        }

        $request->validate([
            'screenshots'        => 'required|array|min:1',
            'screenshots.*'      => 'image|mimes:jpg,jpeg,png,webp|max:5120',
            'attachment_types'   => 'nullable|array',
            'attachment_types.*' => 'nullable|in:invoice,product',
            'default_type'       => 'nullable|in:invoice,product',
            'attachment_type'    => 'nullable|in:invoice,product',
        ]);

        $attachmentTypes = $request->input('attachment_types', []);
        $defaultType     = $request->input('default_type') ?: $request->input('attachment_type');
        $uploadedFiles   = $request->file('screenshots');
        $totalFiles      = count($uploadedFiles);

        $savedAttachments = [];

        foreach ($uploadedFiles as $order => $file) {
            $ext      = $file->getClientOriginalExtension() ?: 'jpg';
            $filename = time() . '_' . ($order + 1) . '_' . uniqid() . '.' . $ext;
            $folder   = 'comparison_evidence/' . $procurement->id . '/' . date('Y/m');
            $fullPath = $folder . '/' . $filename;

            $stored = $this->storeEvidenceFile($file, $folder, $filename, $fullPath, $procurement->id);

            $rawName       = (string) $file->getClientOriginalName();
            $isInvoiceName = (bool) preg_match('/(nota|invoice|struk|checkout|cart|keranjang|pembayaran|bayar|tagihan|ringkasan)/i', $rawName);
            $isProductName = (bool) preg_match('/(produk|product|item|barang|etalase|pdp|katalog)/i', $rawName);

            if (!empty($attachmentTypes[$order])) {
                $detectedType = $attachmentTypes[$order];
            } elseif (!empty($defaultType)) {
                $detectedType = $defaultType;
            } elseif ($isInvoiceName) {
                $detectedType = 'invoice';
            } elseif ($isProductName) {
                $detectedType = 'product';
            } else {
                $detectedType = ($totalFiles % 2 === 0)
                    ? ($order % 2 === 0 ? 'product' : 'invoice')
                    : 'invoice';
            }

            $savedAttachments[] = [
                'file_path'       => $stored['path'],
                'disk'            => $stored['disk'],
                'original_name'   => $file->getClientOriginalName(),
                'attachment_type' => $detectedType,
                'mode'            => $mode,
                'sort_order'      => $order + 1,
            ];
        }

        $isConsumable = $this->isConsumableProcurement($procurement);

        // AI dipanggil di LUAR transaksi, supaya transaksi tidak menganggur selama menunggu.
        try {
            // Tokopedia memakai ekstraksi AI yang sama dengan "others".
            $aiMode    = $mode === 'tokopedia' ? 'others' : $mode;
            $extracted = $this->ai->extractVendors($uploadedFiles, $aiMode, null, !$isConsumable);
        } catch (Throwable $e) {
            DB::reconnect();
            Log::error('AI Scan Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
                'mode'           => $mode,
            ]);

            return back()->with('error', 'Failed to scan screenshot: ' . $e->getMessage());
        }

        // Koneksi MySQL bisa sudah diputus server selama menunggu AI.
        DB::reconnect();

        if (empty($extracted)) {
            return back()->with('error', 'AI did not detect vendor data from the screenshots.');
        }

        DB::beginTransaction();
        try {
            $groupedVendors = [];

            foreach ($extracted as $index => $item) {
                if ($mode === 'shopee') {
                    $vendorKey          = 'shopee';
                    $displayVendorName  = 'Shopee';
                    $displayMarketplace = 'Shopee';
                } elseif ($mode === 'monotaro') {
                    $vendorKey          = 'monotaro';
                    $displayVendorName  = 'Monotaro';
                    $displayMarketplace = 'Monotaro';
                } else {
                    $rawVendorName  = trim((string) ($item['vendor_name'] ?? ''));
                    $rawMarketplace = trim((string) ($item['marketplace'] ?? ''));

                    if ($rawVendorName === '' || strtolower($rawVendorName) === 'others' || strtolower($rawVendorName) === 'auto') {
                        $rawVendorName = $rawMarketplace !== ''
                            ? ucfirst($rawMarketplace) . ' - Vendor ' . ($index + 1)
                            : 'Vendor ' . ($index + 1);
                    }

                    $vendorKey          = strtolower($rawVendorName);
                    $displayVendorName  = $rawVendorName;
                    $displayMarketplace = $mode === 'tokopedia'
                        ? 'Tokopedia'
                        : (($rawMarketplace !== '' && strtolower($rawMarketplace) !== 'others' && strtolower($rawMarketplace) !== 'auto')
                            ? ucfirst($rawMarketplace)
                            : ucfirst($mode));
                }

                $entryShipping = max((float) ($item['shipping_cost'] ?? 0), 0.0);
                $entryDiscount = max((float) ($item['discount_voucher'] ?? 0), 0.0);
                $entryTax      = max((float) ($item['tax_ppn'] ?? 0), 0.0);
                $entrySubtotal = max((float) ($item['subtotal'] ?? 0), 0.0);
                $entryTotal    = max((float) ($item['total_price'] ?? 0), 0.0);
                $entryEstDel   = trim((string) ($item['estimated_delivery'] ?? ''));
                $entryNotes    = trim((string) ($item['notes'] ?? ''));

                $ratingStar  = min(max((float) ($item['rating_star'] ?? $item['rating'] ?? 0), 0.0), 5.0);
                $soldCount   = max((int) ($item['sold_count'] ?? $item['sold'] ?? 0), 0);
                $reviewCount = max((int) ($item['review_count'] ?? $item['reviews'] ?? 0), 0);

                if (!isset($groupedVendors[$vendorKey])) {
                    $groupedVendors[$vendorKey] = [
                        'vendor_name'        => $displayVendorName,
                        'marketplace'        => $displayMarketplace,
                        'items'              => [],
                        'subtotal'           => 0.0,
                        'shipping_cost'      => 0.0,
                        'discount_voucher'   => 0.0,
                        'tax_ppn'            => 0.0,
                        'total_price'        => 0.0,
                        'estimated_delivery' => $entryEstDel !== '' ? $entryEstDel : null,
                        'notes'              => $entryNotes !== '' ? $entryNotes : null,
                        'rating_star'        => $ratingStar,
                        'sold_count'         => $soldCount,
                        'review_count'       => $reviewCount,
                    ];
                }

                if (!empty($item['items']) && is_array($item['items'])) {
                    foreach ($item['items'] as $it) {
                        $productName = trim((string) ($it['product_name'] ?? '-'));
                        if ($productName === '' || $this->isNonProductAddOn($productName)) {
                            continue;
                        }

                        $qty       = max((float) ($it['quantity'] ?? 1), 1.0);
                        $unitPrice = isset($it['unit_price']) && is_numeric($it['unit_price']) && (float) $it['unit_price'] > 0
                            ? (float) $it['unit_price']
                            : (isset($it['subtotal']) && is_numeric($it['subtotal']) ? ((float) $it['subtotal'] / $qty) : 0.0);
                        $subtotal  = isset($it['subtotal']) && is_numeric($it['subtotal']) && (float) $it['subtotal'] > 0
                            ? (float) $it['subtotal']
                            : ($qty * $unitPrice);

                        $groupedVendors[$vendorKey]['items'][] = [
                            'product_name' => $productName,
                            'variant'      => $it['variant'] ?? null,
                            'sku'          => $it['sku'] ?? null,
                            'image_url'    => $it['image_url'] ?? null,
                            'quantity'     => $qty,
                            'unit_price'   => $unitPrice,
                            'subtotal'     => $subtotal,
                            'stock_status' => $it['stock_status'] ?? null,
                            'weight'       => $this->parseWeightValue($it['weight'] ?? null),
                        ];
                    }
                }

                $groupedVendors[$vendorKey]['subtotal']         = max($groupedVendors[$vendorKey]['subtotal'], $entrySubtotal);
                $groupedVendors[$vendorKey]['shipping_cost']    = max($groupedVendors[$vendorKey]['shipping_cost'], $entryShipping);
                $groupedVendors[$vendorKey]['discount_voucher'] = max($groupedVendors[$vendorKey]['discount_voucher'], $entryDiscount);
                $groupedVendors[$vendorKey]['tax_ppn']          = max($groupedVendors[$vendorKey]['tax_ppn'], $entryTax);
                $groupedVendors[$vendorKey]['total_price']      = max($groupedVendors[$vendorKey]['total_price'], $entryTotal);
                $groupedVendors[$vendorKey]['rating_star']      = max($groupedVendors[$vendorKey]['rating_star'], $ratingStar);
                $groupedVendors[$vendorKey]['sold_count']       = max($groupedVendors[$vendorKey]['sold_count'], $soldCount);
                $groupedVendors[$vendorKey]['review_count']     = max($groupedVendors[$vendorKey]['review_count'], $reviewCount);

                if ($entryEstDel !== '') {
                    $groupedVendors[$vendorKey]['estimated_delivery'] = $entryEstDel;
                }
                if ($entryNotes !== '') {
                    $groupedVendors[$vendorKey]['notes'] = $entryNotes;
                }
            }

            $vendorIdByKey = [];
            $firstSavedVendorId = null;

            foreach ($groupedVendors as $vendorKey => $data) {
                $itemsSubtotal = (float) collect($data['items'])->sum('subtotal');
                $subtotal      = $itemsSubtotal > 0 ? $itemsSubtotal : (float) $data['subtotal'];

                $computedTotal = max(
                    $subtotal + (float) $data['shipping_cost'] - (float) $data['discount_voucher'] + (float) $data['tax_ppn'],
                    0.0
                );
                $totalPrice = (float) $data['total_price'] > 0
                    ? (float) $data['total_price']
                    : $computedTotal;

                $totalBeforeTax = max($totalPrice - (float) $data['tax_ppn'], 0.0);

                $existingVendor = in_array($mode, ['shopee', 'monotaro'], true)
                    ? $procurement->vendors()
                        ->where(function ($q) use ($mode) {
                            $q->whereRaw('LOWER(TRIM(vendor_name)) = ?', [$mode])
                              ->orWhereRaw('LOWER(TRIM(marketplace)) = ?', [$mode]);
                        })
                        ->first()
                    : $procurement->vendors()
                        ->whereRaw('LOWER(TRIM(vendor_name)) = ?', [strtolower(trim($data['vendor_name']))])
                        ->first();

                if ($existingVendor) {
                    if (!empty($data['items'])) {
                        $existingVendor->items()->delete();
                        foreach ($data['items'] as $j => $newItem) {
                            $existingVendor->items()->create([
                                'product_name' => $newItem['product_name'],
                                'variant'      => $newItem['variant'],
                                'sku'          => $newItem['sku'],
                                'image_url'    => $newItem['image_url'],
                                'quantity'     => $newItem['quantity'],
                                'unit_price'   => $newItem['unit_price'],
                                'subtotal'     => $newItem['subtotal'],
                                'stock_status' => $newItem['stock_status'],
                                'weight'       => $newItem['weight'],
                                'sort_order'   => $j + 1,
                            ]);
                        }
                    }

                    $updatePayload = [
                        'vendor_name'      => in_array($mode, ['shopee', 'monotaro'], true) ? ucfirst($mode) : $existingVendor->vendor_name,
                        'marketplace'      => in_array($mode, ['shopee', 'monotaro'], true) ? ucfirst($mode) : ($existingVendor->marketplace ?: $data['marketplace']),
                        'subtotal'         => $subtotal,
                        'shipping_cost'    => (float) $data['shipping_cost'],
                        'discount_voucher' => (float) $data['discount_voucher'],
                        'tax_ppn'          => (float) $data['tax_ppn'],
                        'total_before_tax' => $totalBeforeTax,
                        'total_price'      => $totalPrice,
                        'notes'            => $this->stripSawMarker($data['notes'] ?? $existingVendor->notes),
                    ];

                    if (!empty($data['estimated_delivery'])) {
                        $updatePayload['estimated_delivery'] = $data['estimated_delivery'];
                    }

                    if ($isConsumable) {
                        $this->resetCriteriaColumnsIfExist($updatePayload);
                    } else {
                        $this->applyCriteriaColumnsIfExist($updatePayload, $data);
                    }

                    $existingVendor->update($updatePayload);
                    $vendor = $existingVendor;
                } else {
                    $createPayload = [
                        'vendor_name'        => $data['vendor_name'],
                        'marketplace'        => $data['marketplace'],
                        'estimated_delivery' => $data['estimated_delivery'],
                        'notes'              => $this->stripSawMarker($data['notes']),
                        'subtotal'           => $subtotal,
                        'shipping_cost'      => (float) $data['shipping_cost'],
                        'discount_voucher'   => (float) $data['discount_voucher'],
                        'tax_ppn'            => (float) $data['tax_ppn'],
                        'total_before_tax'   => $totalBeforeTax,
                        'total_price'        => $totalPrice,
                        'sort_order'         => $procurement->vendors()->count() + 1,
                    ];

                    if ($isConsumable) {
                        $this->resetCriteriaColumnsIfExist($createPayload);
                    } else {
                        $this->applyCriteriaColumnsIfExist($createPayload, $data);
                    }

                    $vendor = $procurement->vendors()->create($createPayload);

                    foreach ($data['items'] as $j => $item) {
                        $vendor->items()->create([
                            'product_name' => $item['product_name'],
                            'variant'      => $item['variant'],
                            'sku'          => $item['sku'],
                            'image_url'    => $item['image_url'],
                            'quantity'     => $item['quantity'],
                            'unit_price'   => $item['unit_price'],
                            'subtotal'     => $item['subtotal'],
                            'stock_status' => $item['stock_status'],
                            'weight'       => $item['weight'],
                            'sort_order'   => $j + 1,
                        ]);
                    }
                }

                $vendorIdByKey[$vendorKey] = $vendor->id;
                $firstSavedVendorId ??= $vendor->id;
            }

            if (!$isConsumable) {
                $this->recalculateSawScores($procurement);
            }

            $this->autoPickWinner($procurement);

            $defaultVendorId = match ($mode) {
                'shopee'   => $vendorIdByKey['shopee'] ?? $firstSavedVendorId,
                'monotaro' => $vendorIdByKey['monotaro'] ?? $firstSavedVendorId,
                default    => $firstSavedVendorId,
            };

            $hasAttachmentTypeCol = Schema::hasTable('procurement_comparison_attachments')
                && Schema::hasColumn('procurement_comparison_attachments', 'attachment_type');

            foreach ($savedAttachments as $att) {
                $attVendorId = $vendorIdByKey[$att['mode']] ?? $defaultVendorId;

                $attPayload = [
                    'procurement_request_id' => $procurement->id,
                    'procurement_vendor_id'  => $attVendorId,
                    'mode'                   => $att['mode'],
                    'file_path'              => $att['file_path'],
                    'disk'                   => $att['disk'],
                    'original_name'          => $att['original_name'],
                    'sort_order'             => $att['sort_order'],
                ];

                if ($hasAttachmentTypeCol) {
                    $attPayload['attachment_type'] = $att['attachment_type'];
                }

                ProcurementComparisonAttachment::create($attPayload);
            }

            DB::commit();

            $message = $isConsumable
                ? count($groupedVendors) . ' vendors/channels processed successfully (final consumable checkout total mode).'
                : count($groupedVendors) . ' vendors/channels processed successfully (SAW mode: rating, units sold & price).';

            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('success', $message);
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('AI Scan Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
                'mode'           => $mode,
            ]);

            return back()->with('error', 'Failed to scan screenshot: ' . $e->getMessage());
        }
    }

    private function applyCriteriaColumnsIfExist(array &$payload, array $data): void
    {
        if (Schema::hasColumn('procurement_vendors', 'rating_star')) {
            $payload['rating_star'] = (float) ($data['rating_star'] ?? 0);
        }
        if (Schema::hasColumn('procurement_vendors', 'sold_count')) {
            $payload['sold_count'] = (int) ($data['sold_count'] ?? 0);
        }
        if (Schema::hasColumn('procurement_vendors', 'review_count')) {
            $payload['review_count'] = (int) ($data['review_count'] ?? 0);
        }
    }

    private function recalculateSawScores(ProcurementRequest $procurement): void
    {
        if (!Schema::hasColumn('procurement_vendors', 'saw_score')) {
            return;
        }

        $vendors = $procurement->vendors()->get();
        if ($vendors->isEmpty()) {
            return;
        }

        $prices  = $vendors->map(fn ($v) => (float) $v->total_price)->filter(fn ($p) => $p > 0);
        $minPrice = $prices->isNotEmpty() ? $prices->min() : 0.0;
        $maxRating = max((float) $vendors->max('rating_star'), 5.0);
        $maxSold   = max((float) $vendors->max('sold_count'), 1.0);
        $maxReview = max((float) $vendors->max('review_count'), 1.0);

        foreach ($vendors as $v) {
            $price = (float) $v->total_price;
            $cPrice  = ($price > 0 && $minPrice > 0) ? ($minPrice / $price) : 0.0;
            $cRating = ((float) ($v->rating_star ?? 0)) / $maxRating;
            $cSold   = log10(1 + max((float) ($v->sold_count ?? 0), 0)) / log10(1 + $maxSold);
            $cReview = log10(1 + max((float) ($v->review_count ?? 0), 0)) / log10(1 + $maxReview);

            $score = (0.45 * $cPrice) + (0.25 * $cRating) + (0.20 * $cSold) + (0.10 * $cReview);
            $v->update(['saw_score' => round($score, 4)]);
        }
    }

    private function stripSawMarker(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }
        $clean = trim((string) preg_replace('/<!--SAW_CANDIDATES:.*?-->/s', '', $notes));
        return $clean !== '' ? $clean : null;
    }

    private function resetCriteriaColumnsIfExist(array &$payload): void
    {
        foreach (['rating_star', 'sold_count', 'review_count', 'saw_score'] as $col) {
            if (Schema::hasColumn('procurement_vendors', $col)) {
                $payload[$col] = 0;
            }
        }
    }

    private function syncAttachmentsWithSawWinners(ProcurementRequest $procurement): void
    {
        if (!Schema::hasTable('procurement_comparison_attachments')) {
            return;
        }

        $attachments = ProcurementComparisonAttachment::where('procurement_request_id', $procurement->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($attachments->isEmpty()) {
            return;
        }

        $vendors = $procurement->vendors()->with('items')->get();
        $winnerVendor = $vendors->firstWhere('is_winner', true) ?? $vendors->first();
        $hasSawCol = Schema::hasColumn('procurement_comparison_attachments', 'is_saw_selected');

        foreach ($attachments as $att) {
            $isTrue = $winnerVendor && ((int) $att->procurement_vendor_id === (int) $winnerVendor->id);
            $baseName = str_replace([' [SAW:OK]', ' [SAW:NO]', '[SAW:OK]', '[SAW:NO]'], '', (string) $att->original_name);

            $updateAtt = [
                'original_name' => $baseName . ($isTrue ? ' [SAW:OK]' : ' [SAW:NO]'),
            ];
            if ($hasSawCol) {
                $updateAtt['is_saw_selected'] = $isTrue;
            }
            $att->update($updateAtt);
        }
    }

    private function isNonProductAddOn(string $name): bool
    {
        return (bool) preg_match(
            '/^(proteksi\b|total\s+proteksi\b|asuransi\b|biaya\s+layanan\b|biaya\s+penanganan\b|ongkos\s+kirim\b)/i',
            trim($name)
        );
    }

    public function store(Request $request, ProcurementRequest $procurement)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        $validated = $request->validate([
            'budget_type'                  => 'nullable|in:Budgeted,Non Budgeted',
            'vendors'                      => 'required|array|min:1',
            'vendors.*.vendor_name'        => 'required|string|max:255',
            'vendors.*.marketplace'        => 'nullable|string|max:100',
            'vendors.*.company_name'       => 'nullable|string|max:255',
            'vendors.*.payment_method'     => 'nullable|string|max:255',
            'vendors.*.payment_bank'       => 'nullable|string|max:255',
            'vendors.*.estimated_delivery' => 'nullable|string|max:255',
            'vendors.*.product_url'        => 'nullable|string',
            'vendors.*.notes'              => 'nullable|string',
            'vendors.*.subtotal'           => 'nullable|numeric|min:0',
            'vendors.*.shipping_cost'      => 'nullable|numeric|min:0',
            'vendors.*.discount_voucher'   => 'nullable|numeric|min:0',
            'vendors.*.tax_ppn'            => 'nullable|numeric|min:0',
            'vendors.*.total_price'        => 'nullable|numeric|min:0',
            'vendors.*.tax_note'           => 'nullable|string|max:50',
            'vendors.*.rating_star'        => 'nullable|numeric|min:0|max:5',
            'vendors.*.sold_count'         => 'nullable|integer|min:0',
            'vendors.*.review_count'       => 'nullable|integer|min:0',

            'vendors.*.items'                => 'nullable|array',
            'vendors.*.items.*.product_name' => 'required_with:vendors.*.items|string|max:255',
            'vendors.*.items.*.variant'      => 'nullable|string|max:255',
            'vendors.*.items.*.sku'          => 'nullable|string|max:100',
            'vendors.*.items.*.quantity'     => 'required_with:vendors.*.items|numeric|min:0',
            'vendors.*.items.*.unit_price'   => 'required_with:vendors.*.items|numeric|min:0',
            'vendors.*.items.*.subtotal'     => 'nullable|numeric|min:0',
            'vendors.*.items.*.stock_status' => 'nullable|string|max:50',
            'vendors.*.items.*.weight'       => 'nullable',

            'invoice_screenshots'   => 'nullable|array',
            'invoice_screenshots.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
            'product_screenshots'   => 'nullable|array',
            'product_screenshots.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $isConsumable = $this->isConsumableProcurement($procurement);

        DB::beginTransaction();
        try {
            if (!empty($validated['budget_type'])) {
                $procurement->update(['budget_type' => $validated['budget_type']]);
            }

            $createdVendors = [];

            foreach ($validated['vendors'] as $i => $v) {
                $vendorNameTrimmed = trim((string) $v['vendor_name']);
                $shipping = max((float) ($v['shipping_cost'] ?? 0), 0.0);
                $discount = max((float) ($v['discount_voucher'] ?? 0), 0.0);
                $tax      = max((float) ($v['tax_ppn'] ?? 0), 0.0);

                $normalizedItems = [];
                $itemsSubtotal   = 0.0;
                if (!empty($v['items']) && is_array($v['items'])) {
                    foreach ($v['items'] as $j => $item) {
                        $productName = trim((string) $item['product_name']);
                        if ($this->isNonProductAddOn($productName)) {
                            continue;
                        }

                        $qty       = (float) ($item['quantity'] ?? 1);
                        $unitPrice = (float) ($item['unit_price'] ?? 0);
                        $itemSub   = isset($item['subtotal']) && is_numeric($item['subtotal'])
                            ? (float) $item['subtotal']
                            : ($qty * $unitPrice);

                        $itemsSubtotal += $itemSub;
                        $normalizedItems[] = [
                            'product_name' => $productName,
                            'variant'      => $item['variant'] ?? null,
                            'sku'          => $item['sku'] ?? null,
                            'quantity'     => $qty,
                            'unit_price'   => $unitPrice,
                            'subtotal'     => $itemSub,
                            'stock_status' => $item['stock_status'] ?? null,
                            'weight'       => $this->parseWeightValue($item['weight'] ?? null),
                            'sort_order'   => $j + 1,
                        ];
                    }
                }

                $subtotal       = !empty($normalizedItems) ? $itemsSubtotal : max((float) ($v['subtotal'] ?? 0), 0.0);
                $computedTotal  = max($subtotal + $shipping - $discount + $tax, 0.0);
                $totalPrice     = isset($v['total_price']) && (float) $v['total_price'] > 0
                    ? (float) $v['total_price']
                    : $computedTotal;
                $totalBeforeTax = max($totalPrice - $tax, 0.0);

                $existingVendor = $procurement->vendors()
                    ->whereRaw('LOWER(TRIM(vendor_name)) = ?', [strtolower($vendorNameTrimmed)])
                    ->first();

                if ($existingVendor) {
                    $updatePayload = [
                        'vendor_name'        => $vendorNameTrimmed,
                        'marketplace'        => $v['marketplace'] ?? $existingVendor->marketplace,
                        'company_name'       => $v['company_name'] ?? $existingVendor->company_name,
                        'payment_method'     => $v['payment_method'] ?? $existingVendor->payment_method,
                        'payment_bank'       => $v['payment_bank'] ?? $existingVendor->payment_bank,
                        'estimated_delivery' => $v['estimated_delivery'] ?? $existingVendor->estimated_delivery,
                        'product_url'        => $v['product_url'] ?? $existingVendor->product_url,
                        'notes'              => isset($v['notes']) ? $this->stripSawMarker($v['notes']) : $existingVendor->notes,
                        'subtotal'           => $subtotal,
                        'shipping_cost'      => $shipping,
                        'discount_voucher'   => $discount,
                        'tax_ppn'            => $tax,
                        'total_before_tax'   => $totalBeforeTax,
                        'total_price'        => $totalPrice,
                        'tax_note'           => $v['tax_note'] ?? $existingVendor->tax_note,
                    ];

                    if ($isConsumable) {
                        $this->resetCriteriaColumnsIfExist($updatePayload);
                    } else {
                        $this->applyCriteriaColumnsIfExist($updatePayload, $v);
                    }

                    $existingVendor->update($updatePayload);
                    $vendor = $existingVendor;
                } else {
                    $createPayload = [
                        'vendor_name'        => $vendorNameTrimmed,
                        'marketplace'        => $v['marketplace'] ?? null,
                        'company_name'       => $v['company_name'] ?? null,
                        'payment_method'     => $v['payment_method'] ?? null,
                        'payment_bank'       => $v['payment_bank'] ?? null,
                        'estimated_delivery' => $v['estimated_delivery'] ?? null,
                        'product_url'        => $v['product_url'] ?? null,
                        'notes'              => $this->stripSawMarker($v['notes'] ?? null),
                        'subtotal'           => $subtotal,
                        'shipping_cost'      => $shipping,
                        'discount_voucher'   => $discount,
                        'tax_ppn'            => $tax,
                        'total_before_tax'   => $totalBeforeTax,
                        'total_price'        => $totalPrice,
                        'tax_note'           => $v['tax_note'] ?? null,
                        'sort_order'         => $procurement->vendors()->count() + $i + 1,
                    ];

                    if ($isConsumable) {
                        $this->resetCriteriaColumnsIfExist($createPayload);
                    } else {
                        $this->applyCriteriaColumnsIfExist($createPayload, $v);
                    }

                    $vendor = $procurement->vendors()->create($createPayload);
                }

                $createdVendors[] = $vendor;

                if (!empty($normalizedItems)) {
                    $vendor->items()->delete();
                    foreach ($normalizedItems as $itemData) {
                        $vendor->items()->create($itemData);
                    }
                }
            }

            $primaryVendorId = $createdVendors[0]->id ?? null;
            $this->storeManualAttachments($request, $procurement, $primaryVendorId);

            if (!$isConsumable) {
                $this->recalculateSawScores($procurement);
            }

            $this->autoPickWinner($procurement);

            DB::commit();

            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('success', $isConsumable
                    ? 'Vendor data saved and cheapest total winner selected automatically.'
                    : 'Vendor data saved and SAW ranking (price, rating, sold) calculated automatically.');
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Store Vendor Comparison Error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Failed to save vendor data: ' . $e->getMessage());
        }
    }

    private function storeManualAttachments(Request $request, ProcurementRequest $procurement, ?int $vendorId): void
    {
        $groups = [
            'invoice' => $request->file('invoice_screenshots', []),
            'product' => $request->file('product_screenshots', []),
        ];

        $sort = method_exists($procurement, 'attachments')
            ? ($procurement->attachments()->max('sort_order') ?? 0)
            : 0;

        $hasAttachmentTypeCol = Schema::hasTable('procurement_comparison_attachments')
            && Schema::hasColumn('procurement_comparison_attachments', 'attachment_type');

        foreach ($groups as $type => $files) {
            if (!is_array($files)) {
                continue;
            }

            foreach ($files as $file) {
                if (!$file || !$file->isValid()) {
                    continue;
                }

                $sort++;
                $ext      = $file->getClientOriginalExtension() ?: 'jpg';
                $filename = time() . '_' . $type . '_' . $sort . '_' . uniqid() . '.' . $ext;
                $folder   = 'comparison_evidence/' . $procurement->id . '/' . date('Y/m');
                $fullPath = $folder . '/' . $filename;

                $stored = $this->storeEvidenceFile($file, $folder, $filename, $fullPath, $procurement->id);

                $payload = [
                    'procurement_request_id' => $procurement->id,
                    'procurement_vendor_id'  => $vendorId,
                    'mode'                   => 'manual',
                    'file_path'              => $stored['path'],
                    'disk'                   => $stored['disk'],
                    'original_name'          => $file->getClientOriginalName(),
                    'sort_order'             => $sort,
                ];

                if ($hasAttachmentTypeCol) {
                    $payload['attachment_type'] = $type;
                }

                ProcurementComparisonAttachment::create($payload);
            }
        }
    }

    private function storeEvidenceFile($file, string $folder, string $filename, string $fullPath, int $procurementId): array
    {
        try {
            if (config('filesystems.disks.r2')) {
                $ok = Storage::disk('r2')->put($fullPath, file_get_contents($file->getRealPath()));
                if ($ok) {
                    return ['path' => $fullPath, 'disk' => 'r2'];
                }
            }
        } catch (Throwable $e) {
            Log::warning('Fallback simpan bukti scan dari disk r2 ke public: ' . $e->getMessage(), [
                'procurement_id' => $procurementId,
                'file'           => $fullPath,
            ]);
        }

        Storage::disk('public')->putFileAs($folder, $file, $filename);
        return ['path' => $fullPath, 'disk' => 'public'];
    }

    public function selectVendor(ProcurementRequest $procurement, ProcurementVendor $vendor)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if ((int) $vendor->procurement_request_id !== (int) $procurement->id) {
            abort(404);
        }

        if ($procurement->status === 'rejected') {
            return back()->with('error', 'Cannot select a vendor for a rejected PR.');
        }

        if ((float) $vendor->total_price <= 0) {
            return back()->with('error', 'Cannot select a vendor with an invalid total price.');
        }

        $finalStatus = $this->findFinalComparison($procurement)?->status;
        $isLockedFinal = in_array($finalStatus, ['final_approved', 'received', 'completed'], true);

        DB::transaction(function () use ($procurement, $vendor, $isLockedFinal) {
            $procurement->vendors()->update(['is_winner' => false]);
            $vendor->update(['is_winner' => true]);

            if (!$isLockedFinal) {
                $procurement->update(['status' => 'processed']);
            }
        });

        return back()->with('success', 'Winning vendor selected: ' . $vendor->vendor_name . '.');
    }

    public function destroy(Request $request, $firstParam, $secondParam = null)
    {
        $target = $secondParam ?? $firstParam;

        if ($target instanceof ProcurementVendor) {
            $vendor = $target->loadMissing('procurementRequest');
        } elseif ($target instanceof ProcurementComparison) {
            $vendor = ProcurementVendor::with('procurementRequest')
                ->where('procurement_request_id', $target->procurement_request_id)
                ->where('vendor_name', $target->vendor_name)
                ->first() ?? ProcurementVendor::with('procurementRequest')->findOrFail($target->id);
        } else {
            $vendor = ProcurementVendor::with('procurementRequest')->findOrFail((int) $target);
        }

        $procurement = $vendor->procurementRequest;
        if (!$procurement && $firstParam instanceof ProcurementRequest) {
            $procurement = $firstParam;
        }

        if ($procurement) {
            $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');
        }

        DB::transaction(function () use ($vendor, $procurement) {
            if (class_exists(ProcurementComparisonAttachment::class) && Schema::hasTable('procurement_comparison_attachments')) {
                $vendorAttachments = ProcurementComparisonAttachment::where('procurement_vendor_id', $vendor->id)->get();
                foreach ($vendorAttachments as $att) {
                    $this->deleteAttachmentRecord($att);
                }
            }

            if (method_exists($vendor, 'items')) {
                $vendor->items()->delete();
            }

            $vendor->delete();

            if ($procurement) {
                $remainingVendorsCount = $procurement->vendors()->count();

                if ($remainingVendorsCount === 0 && class_exists(ProcurementComparisonAttachment::class) && Schema::hasTable('procurement_comparison_attachments')) {
                    $orphanAttachments = ProcurementComparisonAttachment::where('procurement_request_id', $procurement->id)->get();
                    foreach ($orphanAttachments as $att) {
                        $this->deleteAttachmentRecord($att);
                    }
                } else {
                    if (!$this->isConsumableProcurement($procurement)) {
                        $this->recalculateSawScores($procurement);
                    }
                    $this->autoPickWinner($procurement);
                }
            }
        });

        return back()->with('success', 'Vendor dan bukti gambarnya berhasil dihapus.');
    }

    private function deleteAttachmentRecord(ProcurementComparisonAttachment $att): void
    {
        $path = ltrim((string) ($att->file_path ?? ''), '/');
        $disk = (string) ($att->disk ?? '');

        if ($path !== '') {
            $disksToTry = array_values(array_filter(array_unique([
                $disk,
                'r2',
                'supabase-procurement_request',
                'public',
            ])));

            foreach ($disksToTry as $d) {
                try {
                    if (config("filesystems.disks.{$d}") && Storage::disk($d)->exists($path)) {
                        Storage::disk($d)->delete($path);
                    }
                } catch (Throwable $e) {
                    Log::warning("Gagal menghapus file lampiran di disk {$d}: " . $e->getMessage(), [
                        'attachment_id' => $att->id,
                        'file_path'     => $path,
                    ]);
                }
            }
        }

        $att->delete();
    }

    private function authorizeProcurementAccess(ProcurementRequest $procurement, string $message): void
    {
        $user = auth()->user();

        if (!$user || $user->hasAnyRole(['Super Admin', 'Admin'])) {
            return;
        }

        if ($user->hasRole('Admin Departemen')) {
            if ($procurement->department_id !== $user->department_id) {
                abort(403, $message);
            }
            return;
        }

        if ($procurement->user_id !== $user->id) {
            abort(403, $message);
        }
    }

    public function autoPickWinner(ProcurementRequest $procurement): void
    {
        DB::transaction(function () use ($procurement) {
            $allVendors = $procurement->vendors()->with('items')->get();

            $procurement->vendors()->update(['is_winner' => false]);

            if ($allVendors->isEmpty()) {
                $procurement->unsetRelation('vendors');
                $procurement->unsetRelation('winnerVendor');
                return;
            }

            $validVendors = $allVendors
                ->filter(fn (ProcurementVendor $v) => trim((string) $v->vendor_name) !== '' && (float) $v->total_price > 0)
                ->values();

            if ($validVendors->isEmpty()) {
                $procurement->unsetRelation('vendors');
                $procurement->unsetRelation('winnerVendor');
                return;
            }

            $isConsumable = $this->isConsumableProcurement($procurement);
            $hasSawScores = !$isConsumable
                && Schema::hasColumn('procurement_vendors', 'saw_score')
                && $validVendors->contains(fn (ProcurementVendor $v) => (float) ($v->saw_score ?? 0) > 0);

            $winner = $validVendors
                ->sort(function ($a, $b) use ($hasSawScores) {
                    if ($hasSawScores) {
                        $scoreA = (float) ($a->saw_score ?? 0);
                        $scoreB = (float) ($b->saw_score ?? 0);
                        if (abs($scoreA - $scoreB) > 1e-9) {
                            return $scoreB <=> $scoreA;
                        }
                    }

                    $priceA = (float) $a->total_price;
                    $priceB = (float) $b->total_price;

                    if (abs($priceA - $priceB) > 1e-9) {
                        return $priceA <=> $priceB;
                    }

                    $daysA = $this->extractDeliveryDays($a->estimated_delivery);
                    $daysB = $this->extractDeliveryDays($b->estimated_delivery);
                    if (abs($daysA - $daysB) > 1e-9) {
                        return $daysA <=> $daysB;
                    }

                    return (int) $a->id <=> (int) $b->id;
                })
                ->first();

            if ($winner) {
                $procurement->vendors()->where('id', $winner->id)->update(['is_winner' => true]);
            }

            $procurement->unsetRelation('vendors');
            $procurement->unsetRelation('winnerVendor');
        });
    }

    private function parseWeightValue(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            return max((float) $raw, 0.0);
        }
        $normalized = str_replace(',', '.', (string) $raw);
        if (preg_match('/(\d+(?:\.\d+)?)/', $normalized, $m)) {
            return max((float) $m[1], 0.0);
        }
        return null;
    }

    private function extractDeliveryDays(?string $estimatedDelivery): float
    {
        if (empty($estimatedDelivery)) {
            return 7.0;
        }

        if (preg_match('/(\d+(?:[.,]\d+)?)/', $estimatedDelivery, $matches)) {
            return max((float) str_replace(',', '.', $matches[1]), 1.0);
        }

        return 7.0;
    }

    private function getRomawi(int $number): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        return $map[$number] ?? '';
    }
}