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
use Throwable;

class VendorComparisonController extends Controller
{
    public function __construct(
        private ?GeminiVisionService $ai = null
    ) {
        $this->ai = $this->ai ?? new GeminiVisionService();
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
        $finalRecord = $this->findFinalComparison($procurement);
        $currentStatus = $finalRecord?->status ?? $procurement->status;

        if (!in_array($currentStatus, [
            'approved',
            'processed',
            'pending_review_final',
            'pending_final_sign',
            'final_approved',
            'revision',
            'rejected',
        ], true)) {
            return redirect()
                ->route('procurement.show', ['procurementRequest' => $procurement->id])
                ->with('error', 'Vendor Comparison can only be accessed after the PR is approved.');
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

    public function createFinalPr(ProcurementRequest $procurement)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if (!$procurement->winnerVendor) {
            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('error', 'Please select a winning vendor first.');
        }

        $finalRecord = $this->findFinalComparison($procurement);

        if ($finalRecord?->status === 'final_approved' && $finalRecord?->final_number) {
            return redirect()
                ->route('procurement.pdf.final', ['procurementRequest' => $procurement->id])
                ->with('info', 'Final PR already exists and validated.');
        }

        $procurement->load(['winnerVendor.items', 'department']);

        $displayWinnerItems = $this->resolveDisplayWinnerItems($procurement);
        $suggestedFinalNumber = $finalRecord?->final_number ?: $this->generateFinalNumber($procurement);
        $signerOptions = $this->resolveSignerOptions($procurement);

        return view('procurement.comparison.create-final-pr', compact(
            'procurement',
            'suggestedFinalNumber',
            'displayWinnerItems',
            'signerOptions'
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
            'review_notes.required' => 'Catatan revisi atau penolakan wajib diisi.',
        ]);

        $comparison = $this->findFinalComparison($procurement);

        DB::beginTransaction();
        try {
            if ($comparison) {
                $comparison->update([
                    'status' => $validated['decision'],
                ]);
            }

            $procurement->update([
                'status'       => $validated['decision'],
                'review_notes' => $validated['review_notes'],
            ]);

            DB::commit();

            $label = $validated['decision'] === 'rejected'
                ? 'Final PR ditolak.'
                : 'Final PR dikembalikan untuk revisi.';

            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('success', $label);
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Decide Final PR Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
                'decision'       => $validated['decision'],
            ]);

            return back()->withInput()->with('error', 'Gagal memproses keputusan Final PR: ' . $e->getMessage());
        }
    }

    /**
     * Override SAW: Meloloskan item yang sempat terblokir di blok "Tidak Lolos SAW"
     * agar masuk ke daftar barang vendor & perhitungan total.
     */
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
                    $row['category_label'] = 'Diloloskan Manual: ' . $validated['product_name'];
                    $promotedItem = $row;
                    break;
                }
            }
            unset($row);

            if (!$promotedItem) {
                DB::rollBack();
                return back()->with('error', 'Item kandidat tidak ditemukan atau sudah diloloskan sebelumnya.');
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

        if ($lastFinal && $lastFinal->final_number) {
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
        $user = auth()->user();
        $isAdmin = $user->hasAnyRole(['Super Admin', 'Admin']);

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if (!$procurement->winnerVendor) {
            return back()->with('error', 'Winning vendor is missing. Please select winner again.');
        }

        $rules = [
            'budget_type'          => 'required|in:Budgeted,Non Budgeted',
            'final_description'    => 'required|string|max:255',
            'reason_choose_vendor' => 'nullable|string|max:2000',
            'request_date'         => 'required|date',
            'request_by'           => 'required|string|max:255',
            'division'             => 'required|string|max:255',
            'prepared_by'          => 'required|string|max:255',
            'accounting_mgr_name'  => 'nullable|string|max:255',
            'cfo_name'             => 'nullable|string|max:255',
            'ceo_name'             => 'nullable|string|max:255',
        ];

        if ($isAdmin) {
            $rules['final_number'] = [
                'required',
                'string',
                'max:100',
                function ($attribute, $value, $fail) use ($procurement) {
                    $existsInFinal = ProcurementComparison::where('final_number', $value)
                        ->where('procurement_request_id', '!=', $procurement->id)
                        ->exists();

                    $existsInNo = ProcurementRequest::where('no', $value)->exists();

                    if ($existsInFinal || $existsInNo) {
                        $fail('Nomor Final PR ini sudah digunakan.');
                    }
                },
            ];
        }

        $validated = $request->validate($rules);

        $procurement->load(['winnerVendor.items', 'department']);

        DB::beginTransaction();
        try {
            $procurement->update([
                'description'  => $validated['final_description'],
                'request_by'   => $validated['request_by'],
                'division'     => $validated['division'],
                'prepared_by'  => $validated['prepared_by'],
                'status'       => 'processed',
                'review_notes' => null,
            ]);

            ProcurementComparison::where('procurement_request_id', $procurement->id)
                ->update(['is_selected' => 0]);

            $finalData = ProcurementComparison::firstOrNew([
                'procurement_request_id' => $procurement->id,
                'vendor_name'            => $procurement->winnerVendor->vendor_name,
            ]);

            $finalData->fill([
                'request_date'         => $validated['request_date'],
                'total_price'          => $procurement->winnerVendor->total_price,
                'budget_type'          => $validated['budget_type'],
                'reason_choose_vendor' => $validated['reason_choose_vendor'],
                'accounting_mgr_name'  => $validated['accounting_mgr_name'] ?? null,
                'cfo_name'             => $validated['cfo_name'] ?? null,
                'ceo_name'             => $validated['ceo_name'] ?? null,
                'is_selected'          => 1,
                'status'               => 'pending_review_final',
            ]);

            if ($isAdmin && !empty($validated['final_number'])) {
                $finalData->final_number = trim((string) $validated['final_number']);
            } elseif (empty($finalData->final_number)) {
                $finalData->final_number = $this->generateFinalNumber($procurement);
            }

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
                        'notes'                  => 'Otomatis dibuat dari PR: ' . ($finalData->final_number ?? 'DRAFT'),
                    ]);

                    $caSourceItems = $this->resolveDisplayWinnerItems($procurement);
                    foreach ($caSourceItems as $item) {
                        $ca->items()->create([
                            'item_description' => $item->product_name ?? $item->item_name ?? '-',
                            'qty'              => $item->quantity ?? $item->qty ?? 1,
                            'unit'             => 'Pcs',
                            'price'            => $item->unit_price ?? $item->price ?? 0,
                            'purpose'          => 'Pembelian dari vendor ' . $procurement->winnerVendor->vendor_name,
                        ]);
                    }
                }
            }

            $this->notifyAdminsFinalPrCreated($procurement, $finalData);
            $this->notifyUserFinalPrCreated($procurement, $finalData);

            DB::commit();

            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('success', 'Final PR saved. Waiting for Admin format review.');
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
                        "Halo {$admin->name}, ada *PR Final baru* menunggu review format:\n\nNo: {$prNo}\nDept: " . ($procurement->division ?? '-') . "\nTotal: Rp " . number_format((float) $finalData->total_price, 0, ',', '.') . "\n\nSilakan cek di sistem."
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
            $pesan .= "PR Final untuk pengajuan Anda telah dibuat oleh Admin.\n\n";
            $pesan .= "No PR Final: `{$prNo}`\n";
            $pesan .= "Status: *Menunggu Review Format*\n\n";
            $pesan .= "Silakan pantau terus sistem untuk melihat perkembangan statusnya.";

            $wa->send($user->phone_number, $pesan);
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify user (Final PR) failed for PR #' . $procurement->id . ': ' . $e->getMessage());
        }
    }

    public function updateFinalNumber(Request $request, ProcurementRequest $procurement)
    {
        if (!auth()->user()->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can edit the Final PR Number.');
        }

        $fullNumber = trim((string) $request->input('no_prefix')) . '/PR/' . trim((string) $request->input('no_suffix'));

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
            ]);
        } else {
            ProcurementComparison::create([
                'procurement_request_id' => $procurement->id,
                'vendor_name'            => $procurement->winnerVendor->vendor_name ?? '-',
                'total_price'            => $procurement->winnerVendor->total_price ?? 0,
                'final_number'           => $fullNumber,
                'is_selected'            => 1,
            ]);
        }

        return back()->with('success', 'Nomor Final PR berhasil diperbarui menjadi ' . $fullNumber);
    }

    /**
     * Admin menyetujui sekaligus 6 tanda tangan Final PR dan memvalidasi Final PR.
     * Route: PATCH /procurement/{procurementRequest}/approve-all-final-signatures
     */
    public function approveAllFinalSignatures(ProcurementRequest $procurementRequest)
    {
        if (!auth()->user()?->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can approve all final signatures.');
        }

        $procurement = $procurementRequest;

        if (!$procurement->exists) {
            abort(404, 'PR tidak ditemukan.');
        }

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        DB::beginTransaction();
        try {
            $comparison = $this->findFinalComparison($procurement);

            if (!$comparison) {
                $winner = $procurement->winnerVendor()->first();
                if (!$winner) {
                    $this->autoPickWinner($procurement);
                    $winner = $procurement->winnerVendor()->first();
                }

                if (!$winner) {
                    DB::rollBack();
                    return back()->with('error', 'Belum ada Vendor Pemenang yang valid untuk membuat Final PR.');
                }

                $comparison = ProcurementComparison::create([
                    'procurement_request_id' => $procurement->id,
                    'vendor_name'            => $winner->vendor_name,
                    'total_price'            => $winner->total_price,
                    'status'                 => 'pending_review_final',
                    'is_selected'            => 1,
                    'final_number'           => $this->generateFinalNumber($procurement),
                ]);
            }

            $finalNumber = trim((string) ($comparison->final_number ?: $this->generateFinalNumber($procurement)));
            $approverName = auth()->user()?->name ?: 'Approved';
            $nowTimestamp = now();

            $comparisonUpdate = [
                'status'       => 'final_approved',
                'final_number' => $finalNumber,
                'is_selected'  => 1,
            ];

            $sixSigners = [
                'ops_mgr'        => ['status' => 'ops_mgr_signed_at', 'by' => 'ops_mgr_signed_by'],
                'fem_mgr'        => ['status' => 'fem_mgr_signed_at', 'by' => 'fem_mgr_signed_by'],
                'coo'            => ['status' => 'coo_signed_at', 'by' => 'coo_signed_by'],
                'accounting_mgr' => ['status' => 'accounting_mgr_signed_at', 'by' => 'accounting_mgr_signed_by'],
                'cfo'            => ['status' => 'cfo_signed_at', 'by' => 'cfo_signed_by'],
                'ceo'            => ['status' => 'ceo_signed_at', 'by' => 'ceo_signed_by'],
            ];

            foreach ($sixSigners as $key => $cols) {
                foreach ([$key . '_status', $key . '_approval_status', $key . '_sign_status'] as $statusCol) {
                    if (Schema::hasColumn('procurement_comparisons', $statusCol)) {
                        $comparisonUpdate[$statusCol] = 'approved';
                    }
                }
                foreach ([$cols['status'], $key . '_approved_at', $key . '_signed_at'] as $atCol) {
                    if (Schema::hasColumn('procurement_comparisons', $atCol)) {
                        $comparisonUpdate[$atCol] = $nowTimestamp;
                    }
                }
                foreach ([$cols['by'], $key . '_approved_by', $key . '_signed_by'] as $byCol) {
                    if (Schema::hasColumn('procurement_comparisons', $byCol)) {
                        $comparisonUpdate[$byCol] = $approverName;
                    }
                }
            }

            ProcurementComparison::where('procurement_request_id', $procurement->id)
                ->where('id', '!=', $comparison->id)
                ->update(['is_selected' => 0]);

            $comparison->update($comparisonUpdate);

            $procurementUpdate = [
                'status'       => 'processed',
                'review_notes' => 'All 6 Final PR signatures approved by ' . $approverName . '. Final Number: ' . $finalNumber,
            ];

            foreach ($sixSigners as $key => $cols) {
                foreach ([$key . '_status', $key . '_approval_status'] as $statusCol) {
                    if (Schema::hasColumn('procurement_requests', $statusCol)) {
                        $procurementUpdate[$statusCol] = 'approved';
                    }
                }
                foreach ([$cols['status'], $key . '_approved_at', $key . '_signed_at'] as $atCol) {
                    if (Schema::hasColumn('procurement_requests', $atCol)) {
                        $procurementUpdate[$atCol] = $nowTimestamp;
                    }
                }
            }

            $procurement->update($procurementUpdate);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Approve All Final Signatures Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
            ]);

            return back()->with('error', 'Gagal menyetujui 6 tanda tangan Final PR: ' . $e->getMessage());
        }

        $this->notifyUserFinalApproved($procurement, $comparison->fresh());

        return back()->with('success', 'Seluruh 6 tanda tangan Final PR berhasil disetujui dan divalidasi (' . $finalNumber . ').');
    }

    /**
     * Admin menyetujui format PR Final.
     * Route: PATCH /procurement/{procurementRequest}/approve-final-format
     */
    public function approveFinalFormat(ProcurementRequest $procurementRequest)
    {
        $procurement = $procurementRequest;

        if (!$procurement->exists) {
            abort(404, 'PR tidak ditemukan.');
        }

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        DB::beginTransaction();
        try {
            $comparison = $this->findFinalComparison($procurement);

            if (!$comparison) {
                $winner = $procurement->winnerVendor()->first();

                if (!$winner) {
                    $this->autoPickWinner($procurement);
                    $winner = $procurement->winnerVendor()->first();
                }

                if (!$winner) {
                    DB::rollBack();
                    return back()->with('error', 'Belum ada Vendor Pemenang yang valid. Pastikan item vendor sesuai dengan item PR, lalu pilih vendor terlebih dahulu.');
                }

                $comparison = ProcurementComparison::create([
                    'procurement_request_id' => $procurement->id,
                    'vendor_name'            => $winner->vendor_name,
                    'total_price'            => $winner->total_price,
                    'status'                 => 'pending_review_final',
                    'is_selected'            => 1,
                    'final_number'           => $this->generateFinalNumber($procurement),
                ]);
            }

            if (!in_array($comparison->status, ['pending_review_final', 'revision'], true)) {
                DB::rollBack();
                return back()->with('error', 'Format tidak bisa disetujui. Status saat ini: "' . ($comparison->status ?? 'unknown') . '".');
            }

            $resolvedFinalNumber = trim((string) $comparison->final_number);
            if ($resolvedFinalNumber === '') {
                $resolvedFinalNumber = $this->generateFinalNumber($procurement);
            }

            ProcurementComparison::where('procurement_request_id', $procurement->id)
                ->where('id', '!=', $comparison->id)
                ->update(['is_selected' => 0]);

            $comparison->update([
                'final_number' => $resolvedFinalNumber,
                'is_selected'  => 1,
                'status'       => 'pending_final_sign',
            ]);

            $procurement->update([
                'status'       => 'processed',
                'review_notes' => null,
            ]);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Approve Final Format Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
            ]);

            return back()->with('error', 'Gagal menyetujui format PR Final: ' . $e->getMessage());
        }

        $this->notifyUserFormatApproved($procurement, $comparison->fresh());

        return back()->with('success', 'Format PR Final disetujui. Silakan cetak dan minta TTD Manajer.');
    }

    private function notifyUserFormatApproved(ProcurementRequest $procurement, $comparison): void
    {
        try {
            $user = $procurement->user;
            if (!$user || empty($user->phone_number)) {
                return;
            }

            $wa = new WhatsAppService();
            $prNo = $comparison->final_number ?? $procurement->no;
            $winnerVendor = $procurement->winnerVendor;

            $pesan = "Halo *{$user->name}*,\n\n";
            $pesan .= "Format *PR Final* Anda telah disetujui.\n\n";
            $pesan .= "No PR Final: `{$prNo}`\n";
            if ($winnerVendor) {
                $pesan .= "Vendor terpilih: *{$winnerVendor->vendor_name}*\n";
                $pesan .= "Harga: *Rp " . number_format((float) $winnerVendor->total_price, 0, ',', '.') . "*\n";
            }
            $pesan .= "Status: *Menunggu TTD Manajer*\n\n";
            $pesan .= "Silakan ambil dokumen fisiknya di Admin untuk ditandatangani Manajer.";

            $wa->send($user->phone_number, $pesan);
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify user (Format Approved) failed for PR #' . $procurement->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Admin memvalidasi TTD PR Final (setelah dokumen fisik ditandatangani).
     * Route: PATCH /procurement/{procurementRequest}/validate-final-signature
     */
    public function validateFinalSignature(Request $request, ProcurementRequest $procurementRequest)
    {
        $procurement = $procurementRequest;

        if (!$procurement->exists) {
            abort(404, 'PR tidak ditemukan.');
        }

        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        $request->validate([
            'final_number' => [
                'nullable',
                'string',
                'max:100',
                function ($attribute, $value, $fail) use ($procurement) {
                    $value = trim((string) $value);
                    if ($value === '') {
                        return;
                    }

                    $existsInFinal = ProcurementComparison::where('final_number', $value)
                        ->where('procurement_request_id', '!=', $procurement->id)
                        ->exists();

                    $existsInNo = ProcurementRequest::where('no', $value)
                        ->where('id', '!=', $procurement->id)
                        ->exists();

                    if ($existsInFinal || $existsInNo) {
                        $fail('Nomor Final PR ini sudah digunakan.');
                    }
                },
            ],
        ]);

        $comparison = $this->findFinalComparison($procurement);

        if (!$comparison || $comparison->status !== 'pending_final_sign') {
            return back()->with('error', 'PR Final hanya bisa divalidasi setelah Format Review disetujui.');
        }

        if (!$procurement->winnerVendor()->exists()) {
            return back()->with('error', 'Belum ada Vendor Pemenang. Silakan pilih vendor terlebih dahulu.');
        }

        $finalNumber = trim((string) (
            $request->input('final_number')
            ?: $comparison->final_number
            ?: $this->generateFinalNumber($procurement)
        ));

        DB::beginTransaction();
        try {
            ProcurementComparison::where('procurement_request_id', $procurement->id)
                ->where('id', '!=', $comparison->id)
                ->update(['is_selected' => 0]);

            $comparison->update([
                'status'       => 'final_approved',
                'final_number' => $finalNumber,
                'is_selected'  => 1,
            ]);

            $procurement->update([
                'review_notes' => 'PR Final signed by Manager. Final Number: ' . $finalNumber,
            ]);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Validate Final Signature Error: ' . $e->getMessage(), [
                'procurement_id' => $procurement->id,
            ]);

            return back()->with('error', 'Gagal memvalidasi TTD Final: ' . $e->getMessage());
        }

        $this->notifyUserFinalApproved($procurement, $comparison->fresh());

        return back()->with('success', 'TTD Final berhasil divalidasi dengan nomor ' . $finalNumber . '. Anda sekarang bisa membuat PO.');
    }

    private function notifyUserFinalApproved(ProcurementRequest $procurement, $comparison): void
    {
        try {
            $user = $procurement->user;
            if (!$user || empty($user->phone_number)) {
                return;
            }

            $wa = new WhatsAppService();
            $prNo = $comparison?->final_number ?? $procurement->no;
            $total = number_format((float) ($comparison?->total_price ?? 0), 0, ',', '.');

            $pesan = "Halo *{$user->name}*,\n\n";
            $pesan .= "PR Final Anda telah *SELESAI divalidasi* (TTD lengkap).\n\n";
            $pesan .= "No PR Final: `{$prNo}`\n";
            $pesan .= "Total Nilai: *Rp {$total}*\n";
            $pesan .= "Vendor Terpilih: " . ($procurement->winnerVendor->vendor_name ?? '-') . "\n\n";
            $pesan .= "Admin akan segera memproses ke tahap PO. Tunggu informasi lebih lanjut.";

            $wa->send($user->phone_number, $pesan);
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify user (Final Approved) failed for PR #' . $procurement->id . ': ' . $e->getMessage());
        }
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
        $requestedMode = strtolower(trim((string) $request->input('scan_mode', $mode)));
        if ($requestedMode === 'shopee') {
            $mode = 'shopee';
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

        DB::beginTransaction();
        try {
            $procurement->loadMissing('items');

            $extracted = $this->ai->extractVendors($uploadedFiles, $mode);

            if (empty($extracted)) {
                DB::rollBack();
                return back()->with('error', 'AI did not detect vendor data from the screenshots.');
            }

            $groupedVendors = [];

            foreach ($extracted as $index => $item) {
                if ($mode === 'shopee') {
                    $vendorKey = 'shopee';
                    $displayVendorName = 'Shopee';
                    $displayMarketplace = 'Shopee';
                } else {
                    $rawVendorName = trim((string) ($item['vendor_name'] ?? ''));
                    $rawMarketplace = trim((string) ($item['marketplace'] ?? ''));

                    if ($rawVendorName === '' || strtolower($rawVendorName) === 'others' || strtolower($rawVendorName) === 'auto') {
                        $rawVendorName = $rawMarketplace !== ''
                            ? ucfirst($rawMarketplace) . ' - Vendor ' . ($index + 1)
                            : 'Vendor ' . ($index + 1);
                    }

                    $vendorKey = strtolower($rawVendorName);
                    $displayVendorName = $rawVendorName;
                    $displayMarketplace = ($rawMarketplace !== '' && strtolower($rawMarketplace) !== 'others' && strtolower($rawMarketplace) !== 'auto')
                        ? ucfirst($rawMarketplace)
                        : ucfirst($mode);
                }

                $entryCriteria = $this->extractCriteriaFromAiEntry($item);
                $entryShipping = max((float) ($item['shipping_cost'] ?? 0), 0.0);
                $entryDiscount = max((float) ($item['discount_voucher'] ?? 0), 0.0);
                $entryTax      = max((float) ($item['tax_ppn'] ?? 0), 0.0);

                if (!isset($groupedVendors[$vendorKey])) {
                    $groupedVendors[$vendorKey] = [
                        'vendor_name'            => $displayVendorName,
                        'marketplace'            => $displayMarketplace,
                        'raw_items'              => [],
                        'entries'                => [],
                        'items'                  => [],
                        'scan_candidates_log'    => [],
                        'selected_entry_indices' => [],
                        'shipping_cost'          => 0.0,
                        'discount_voucher'       => 0.0,
                        'tax_ppn'                => 0.0,
                        'rating_star'            => $entryCriteria['rating_star'],
                        'sold_count'             => $entryCriteria['sold_count'],
                        'review_count'           => $entryCriteria['review_count'],
                        'estimated_delivery'     => $entryCriteria['estimated_delivery'] !== '' ? $entryCriteria['estimated_delivery'] : null,
                    ];
                }

                $hasEntryItems = false;

                if (!empty($item['items']) && is_array($item['items'])) {
                    foreach ($item['items'] as $it) {
                        $productName = trim((string) ($it['product_name'] ?? '-'));
                        if ($productName === '' || $this->isNonProductAddOn($productName)) {
                            continue;
                        }

                        $hasEntryItems = true;
                        $qty       = max((float) ($it['quantity'] ?? 1), 1.0);
                        $unitPrice = isset($it['unit_price']) && is_numeric($it['unit_price']) && (float) $it['unit_price'] > 0
                            ? (float) $it['unit_price']
                            : (isset($it['subtotal']) && is_numeric($it['subtotal']) ? ((float) $it['subtotal'] / $qty) : 0.0);
                        $subtotal  = isset($it['subtotal']) && is_numeric($it['subtotal']) && (float) $it['subtotal'] > 0
                            ? (float) $it['subtotal']
                            : ($qty * $unitPrice);

                        $itemCriteria = $this->extractCriteriaFromAiEntry($it);

                        $itemRating  = $itemCriteria['rating_star'] > 0 ? $itemCriteria['rating_star'] : $entryCriteria['rating_star'];
                        $itemSold    = $itemCriteria['sold_count'] > 0 ? $itemCriteria['sold_count'] : $entryCriteria['sold_count'];
                        $itemReviews = $itemCriteria['review_count'] > 0 ? $itemCriteria['review_count'] : $entryCriteria['review_count'];
                        $itemEstDel  = $itemCriteria['estimated_delivery'] !== '' ? $itemCriteria['estimated_delivery'] : $entryCriteria['estimated_delivery'];

                        $hasItemShipping = isset($it['shipping_cost']) && is_numeric($it['shipping_cost']);
                        $hasItemDiscount = isset($it['discount_voucher']) && is_numeric($it['discount_voucher']);

                        $groupedVendors[$vendorKey]['raw_items'][] = [
                            '_entry_index'       => $index,
                            '_has_item_shipping' => $hasItemShipping,
                            '_has_item_discount' => $hasItemDiscount,
                            'product_name'       => $productName,
                            'variant'            => $it['variant'] ?? null,
                            'sku'                => $it['sku'] ?? null,
                            'image_url'          => $it['image_url'] ?? null,
                            'quantity'           => $qty,
                            'unit_price'         => $unitPrice,
                            'subtotal'           => $subtotal,
                            'shipping_cost'      => $hasItemShipping ? max((float) $it['shipping_cost'], 0.0) : $entryShipping,
                            'discount_voucher'   => $hasItemDiscount ? max((float) $it['discount_voucher'], 0.0) : $entryDiscount,
                            'estimated_delivery' => $itemEstDel !== '' ? $itemEstDel : null,
                            'rating_star'        => $itemRating,
                            'sold_count'         => $itemSold,
                            'review_count'       => $itemReviews,
                            'stock_status'       => $it['stock_status'] ?? null,
                            'weight'             => $this->parseWeightValue($it['weight'] ?? null),
                        ];
                    }
                }

                $groupedVendors[$vendorKey]['entries'][$index] = [
                    'shipping_cost'    => $entryShipping,
                    'discount_voucher' => $entryDiscount,
                    'tax_ppn'          => $entryTax,
                    'has_items'        => $hasEntryItems,
                ];
            }

            foreach ($groupedVendors as $vendorKey => &$vData) {
                $sawEvaluation = $this->evaluateItemOptionsWithSaw($procurement, $vData['raw_items']);
                $selectedItems = $sawEvaluation['selected_items'];

                $selectedEntryIndices = collect($selectedItems)
                    ->pluck('_entry_index')
                    ->filter(fn ($idx) => $idx !== null)
                    ->unique()
                    ->values()
                    ->all();

                $vData['selected_entry_indices'] = $selectedEntryIndices;

                $finalShipping = 0.0;
                $finalDiscount = 0.0;
                $finalTax      = 0.0;

                foreach ($vData['entries'] as $entryIdx => $entryMeta) {
                    $isSelectedEntry    = in_array($entryIdx, $selectedEntryIndices, true);
                    $isSummaryOnlyEntry = !$entryMeta['has_items'] && !empty($selectedItems);

                    if (!$isSelectedEntry && !$isSummaryOnlyEntry) {
                        continue;
                    }

                    if ($entryMeta['shipping_cost'] > 0) {
                        $finalShipping += $entryMeta['shipping_cost'];
                    } elseif ($isSelectedEntry) {
                        $finalShipping += (float) collect($selectedItems)
                            ->where('_entry_index', $entryIdx)
                            ->filter(fn ($it) => !empty($it['_has_item_shipping']))
                            ->sum('shipping_cost');
                    }

                    if ($entryMeta['discount_voucher'] > 0) {
                        $finalDiscount += $entryMeta['discount_voucher'];
                    } elseif ($isSelectedEntry) {
                        $finalDiscount += (float) collect($selectedItems)
                            ->where('_entry_index', $entryIdx)
                            ->filter(fn ($it) => !empty($it['_has_item_discount']))
                            ->sum('discount_voucher');
                    }

                    $finalTax += $entryMeta['tax_ppn'];
                }

                $vData['shipping_cost']    = $finalShipping;
                $vData['discount_voucher'] = $finalDiscount;
                $vData['tax_ppn']          = $finalTax;

                $mergedItems = [];
                foreach ($selectedItems as $selItem) {
                    $exists = false;
                    foreach ($mergedItems as &$mItem) {
                        $sameSku  = !empty($selItem['sku']) && $mItem['sku'] === $selItem['sku'];
                        $sameName = empty($selItem['sku']) && strtolower($mItem['product_name']) === strtolower($selItem['product_name']);
                        if ($sameSku || $sameName) {
                            $mItem['quantity'] += $selItem['quantity'];
                            $mItem['subtotal'] += $selItem['subtotal'];
                            $exists = true;
                            break;
                        }
                    }
                    unset($mItem);

                    if (!$exists) {
                        $mergedItems[] = $selItem;
                    }
                }

                $vData['items'] = $mergedItems;
                $vData['scan_candidates_log'] = $sawEvaluation['candidates_log'];

                $vData['rating_star']        = (float) collect($mergedItems)->max('rating_star');
                $vData['sold_count']         = (int) collect($mergedItems)->max('sold_count');
                $vData['review_count']       = (int) collect($mergedItems)->max('review_count');
                $firstEstDelivery            = collect($mergedItems)->pluck('estimated_delivery')->filter()->first();
                if (!empty($firstEstDelivery)) {
                    $vData['estimated_delivery'] = $firstEstDelivery;
                }
            }
            unset($vData);

            $hasAttachmentTypeCol = Schema::hasTable('procurement_comparison_attachments')
                && Schema::hasColumn('procurement_comparison_attachments', 'attachment_type');

            $hasSawCol = Schema::hasTable('procurement_comparison_attachments')
                && Schema::hasColumn('procurement_comparison_attachments', 'is_saw_selected');

            $savedVendorIds = [];

            foreach ($groupedVendors as $data) {
                $itemsSubtotal  = (float) collect($data['items'])->sum('subtotal');
                $totalBeforeTax = $itemsSubtotal + (float) $data['shipping_cost'] - (float) $data['discount_voucher'];
                $totalPrice     = max($totalBeforeTax + (float) $data['tax_ppn'], 0.0);

                $existingVendor = $mode === 'shopee'
                    ? $procurement->vendors()
                        ->where(function ($q) {
                            $q->whereRaw('LOWER(TRIM(vendor_name)) = ?', ['shopee'])
                              ->orWhereRaw('LOWER(TRIM(marketplace)) = ?', ['shopee']);
                        })
                        ->first()
                    : $procurement->vendors()
                        ->whereRaw('LOWER(TRIM(vendor_name)) = ?', [strtolower(trim($data['vendor_name']))])
                        ->first();

                $vendor = null;

                if ($existingVendor) {
                    foreach ($data['items'] as $newItem) {
                        $itemWeight = $this->parseWeightValue($newItem['weight'] ?? null);
                        $existingItem = $existingVendor->items()
                            ->where(function ($q) use ($newItem) {
                                if (!empty($newItem['sku'])) {
                                    $q->where('sku', $newItem['sku']);
                                } else {
                                    $q->whereRaw('LOWER(product_name) = ?', [strtolower($newItem['product_name'])]);
                                }
                            })->first();

                        if ($existingItem) {
                            $updateItemPayload = [
                                'quantity' => $existingItem->quantity + $newItem['quantity'],
                                'subtotal' => $existingItem->subtotal + $newItem['subtotal'],
                            ];
                            if ($itemWeight !== null) {
                                $updateItemPayload['weight'] = $itemWeight;
                            }
                            $existingItem->update($updateItemPayload);
                        } else {
                            $existingVendor->items()->create([
                                'product_name' => $newItem['product_name'],
                                'variant'      => $newItem['variant'],
                                'sku'          => $newItem['sku'],
                                'image_url'    => $newItem['image_url'],
                                'quantity'     => $newItem['quantity'],
                                'unit_price'   => $newItem['unit_price'],
                                'subtotal'     => $newItem['subtotal'],
                                'stock_status' => $newItem['stock_status'],
                                'weight'       => $itemWeight,
                                'sort_order'   => $existingVendor->items()->count() + 1,
                            ]);
                        }
                    }

                    $newSubtotal       = (float) $existingVendor->items()->sum('subtotal');
                    $newShipping       = (float) $existingVendor->shipping_cost + (float) $data['shipping_cost'];
                    $newDiscount       = (float) $existingVendor->discount_voucher + (float) $data['discount_voucher'];
                    $newTax            = (float) $existingVendor->tax_ppn + (float) $data['tax_ppn'];
                    $newTotalBeforeTax = $newSubtotal + $newShipping - $newDiscount;
                    $newTotalPrice     = max($newTotalBeforeTax + $newTax, 0.0);

                    $updatePayload = [
                        'vendor_name'      => $mode === 'shopee' ? 'Shopee' : $existingVendor->vendor_name,
                        'marketplace'      => $mode === 'shopee' ? 'Shopee' : ($existingVendor->marketplace ?: $data['marketplace']),
                        'subtotal'         => $newSubtotal,
                        'shipping_cost'    => $newShipping,
                        'discount_voucher' => $newDiscount,
                        'tax_ppn'          => $newTax,
                        'total_before_tax' => $newTotalBeforeTax,
                        'total_price'      => $newTotalPrice,
                        'notes'            => $this->mergeScanCandidatesIntoNotes(
                            $existingVendor->notes ?? null,
                            $data['scan_candidates_log'] ?? []
                        ),
                    ];

                    if (!empty($data['estimated_delivery'])) {
                        $updatePayload['estimated_delivery'] = $data['estimated_delivery'];
                    }

                    $this->appendCriteriaToPayload($updatePayload, $existingVendor, $data);
                    $existingVendor->update($updatePayload);
                } else {
                    $createPayload = [
                        'vendor_name'        => $data['vendor_name'],
                        'marketplace'        => $data['marketplace'],
                        'estimated_delivery' => $data['estimated_delivery'],
                        'notes'              => $this->mergeScanCandidatesIntoNotes(null, $data['scan_candidates_log'] ?? []),
                        'subtotal'           => $itemsSubtotal,
                        'shipping_cost'      => $data['shipping_cost'],
                        'discount_voucher'   => $data['discount_voucher'],
                        'tax_ppn'            => $data['tax_ppn'],
                        'total_before_tax'   => $totalBeforeTax,
                        'total_price'        => $totalPrice,
                        'sort_order'         => $procurement->vendors()->count() + 1,
                    ];

                    $this->appendCriteriaToPayload($createPayload, null, $data);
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
                            'weight'       => $this->parseWeightValue($item['weight'] ?? null),
                            'sort_order'   => $j + 1,
                        ]);
                    }
                }

                $targetVendorId = $existingVendor->id ?? $vendor->id ?? null;
                if ($targetVendorId !== null) {
                    $savedVendorIds[] = $targetVendorId;
                }
            }

            $this->autoPickWinner($procurement);

            $winnerVendorId = $procurement->vendors()->where('is_winner', true)->value('id')
                ?? ($savedVendorIds[0] ?? null);

            foreach ($savedAttachments as $att) {
                $baseName = str_replace([' [SAW:OK]', ' [SAW:NO]', '[SAW:OK]', '[SAW:NO]'], '', (string) $att['original_name']);

                $attPayload = [
                    'procurement_request_id' => $procurement->id,
                    'procurement_vendor_id'  => $winnerVendorId,
                    'mode'                   => $att['mode'],
                    'file_path'              => $att['file_path'],
                    'disk'                   => $att['disk'],
                    'original_name'          => $baseName . ' [SAW:NO]',
                    'sort_order'             => $att['sort_order'],
                ];

                if ($hasAttachmentTypeCol) {
                    $attPayload['attachment_type'] = $att['attachment_type'];
                }

                if ($hasSawCol) {
                    $attPayload['is_saw_selected'] = false;
                }

                ProcurementComparisonAttachment::create($attPayload);
            }

            $this->syncAttachmentsWithSawWinners($procurement);

            DB::commit();

            $itemCounts = $procurement->vendors()->withCount('items')->get()->pluck('items_count')->unique();
            $warning = $itemCounts->count() > 1
                ? ' Perhatian: jumlah item antar vendor belum sama, pastikan semua barang sudah di-scan.'
                : '';

            $message = count($groupedVendors) . ' vendor/kanal berhasil diproses dan digabungkan.' . $warning;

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
        $recommendedItems = collect();

        foreach ($vendors as $v) {
            $notes = (string) ($v->notes ?? '');
            if (preg_match('/<!--SAW_CANDIDATES:(.*?)-->/s', $notes, $m)) {
                $decoded = json_decode($m[1], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $row) {
                        if (!empty($row['is_recommended'])) {
                            $recommendedItems->push($row);
                        }
                    }
                }
            }
        }

        if ($recommendedItems->isEmpty() && $winnerVendor && $winnerVendor->items && $winnerVendor->items->isNotEmpty()) {
            foreach ($winnerVendor->items as $it) {
                $recommendedItems->push([
                    'product_name' => $it->product_name,
                    'variant'      => $it->variant,
                    'unit_price'   => $it->unit_price,
                    'subtotal'     => $it->subtotal,
                ]);
            }
        }

        $recommendedItems = $recommendedItems->values();
        $keywords = collect();

        foreach ($recommendedItems as $rec) {
            $prod = strtolower(trim((string) ($rec['product_name'] ?? '')));
            if ($prod !== '') {
                $keywords->push($prod);
                foreach (preg_split('/[\s\/\-|(),]+/', $prod) as $tok) {
                    $tok = trim($tok);
                    if (mb_strlen($tok) >= 2 && !in_array($tok, ['dan', 'untuk', 'dengan', 'yang', 'meja', 'kerja', 'kantor', 'belajar', 'minimalis', 'printer', 'garansi', 'resmi', 'print', 'scan', 'copy', 'all', 'one', 'ink', 'tank'], true)) {
                        $keywords->push($tok);
                    }
                }
            }

            $priceNum = (int) round((float) ($rec['unit_price'] ?? $rec['subtotal'] ?? 0));
            if ($priceNum > 0) {
                $keywords->push(number_format($priceNum, 0, ',', '.'));
                $keywords->push((string) $priceNum);
            }
        }
        $keywords = $keywords->filter()->unique()->values();

        $hasSawCol = Schema::hasColumn('procurement_comparison_attachments', 'is_saw_selected');
        $selectedIds = [];

        if ($keywords->isNotEmpty()) {
            foreach ($attachments as $att) {
                $nameLower = strtolower((string) ($att->original_name ?? ''));
                foreach ($keywords as $kw) {
                    if ($kw !== '' && str_contains($nameLower, $kw)) {
                        $selectedIds[] = $att->id;
                        break;
                    }
                }
            }
        }

        if (empty($selectedIds) && $recommendedItems->isNotEmpty()) {
            $totalAtt = $attachments->count();
            if ($totalAtt >= 2 && $totalAtt % 2 === 0) {
                $pairsToMark = min($recommendedItems->count(), intdiv($totalAtt, 2));
                $attList = $attachments->values();
                for ($p = 0; $p < $pairsToMark; $p++) {
                    $selectedIds[] = $attList[$p * 2]->id;
                    $selectedIds[] = $attList[$p * 2 + 1]->id;
                }
            } else {
                foreach ($attachments->take($recommendedItems->count()) as $att) {
                    $selectedIds[] = $att->id;
                }
            }
        }

        if (empty($selectedIds) && $winnerVendor) {
            foreach ($attachments as $att) {
                if ((int) $att->procurement_vendor_id === (int) $winnerVendor->id) {
                    $selectedIds[] = $att->id;
                }
            }
        }

        $selectedSet = array_flip(array_unique($selectedIds));

        foreach ($attachments as $att) {
            $isTrue = isset($selectedSet[$att->id]);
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

    private function evaluateItemOptionsWithSaw(ProcurementRequest $procurement, array $rawItems): array
    {
        if (empty($rawItems)) {
            return ['selected_items' => [], 'candidates_log' => []];
        }

        $procurement->loadMissing('items');

        $prRequirements = [];
        if (method_exists($procurement, 'items') && $procurement->items) {
            $prRequirements = $procurement->items->map(function ($prItem) {
                $name = (string) ($prItem->item_name ?? $prItem->product_name ?? $prItem->name ?? '');
                return [
                    'key'      => 'pr_' . $prItem->id,
                    'label'    => $name !== '' ? $name : ('Kebutuhan #' . $prItem->id),
                    'tokens'   => $this->tokenizeProductName($name),
                    'category' => $this->detectProductCategory($name),
                ];
            })->all();
        }

        $weights = [
            'c1' => 0.25,
            'c2' => 0.10,
            'c3' => 0.10,
            'c4' => 0.15,
            'c5' => 0.15,
            'c6' => 0.15,
            'c7' => 0.10,
        ];

        $grouped = [];
        $fallbackTokenGroups = [];
        foreach ($rawItems as $idx => $cand) {
            $groupKey = $this->resolveProductGroupKey(
                $cand['product_name'],
                $idx,
                $prRequirements,
                $fallbackTokenGroups
            );
            $catLabel = $this->resolveGroupDisplayLabel($groupKey, $cand['product_name'], $prRequirements);

            $grouped[$groupKey]['label'] = $catLabel;
            $grouped[$groupKey]['items'][] = [
                'raw' => $cand,
                'idx' => $idx,
            ];
        }

        $batchId       = now()->format('YmdHis') . '-' . substr(uniqid(), -4);
        $selectedItems = [];
        $logs          = [];

        foreach ($grouped as $groupKey => $groupData) {
            $entries = $groupData['items'];
            $count   = count($entries);

            $rows = [];
            foreach ($entries as $pos => $entry) {
                $c = $entry['raw'];
                $price = (float) ($c['unit_price'] > 0 ? $c['unit_price'] : $c['subtotal']);
                $rows[$pos] = [
                    'c1' => max($price, 0.0),
                    'c2' => max((float) ($c['shipping_cost'] ?? 0), 0.0),
                    'c3' => max((float) ($c['discount_voucher'] ?? 0), 0.0),
                    'c4' => $this->extractDeliveryDays($c['estimated_delivery'] ?? null),
                    'c5' => max((float) ($c['rating_star'] ?? 0), 0.0),
                    'c6' => max((float) ($c['sold_count'] ?? 0), 0.0),
                    'c7' => max((float) ($c['review_count'] ?? 0), 0.0),
                ];
            }

            $minC1 = collect($rows)->pluck('c1')->filter(fn ($v) => $v > 0)->min() ?? 0.0;
            $minC2 = collect($rows)->pluck('c2')->filter(fn ($v) => $v > 0)->min() ?? 0.0;
            $maxC3 = (float) collect($rows)->pluck('c3')->max();
            $minC4 = collect($rows)->pluck('c4')->filter(fn ($v) => $v > 0)->min() ?? 0.0;
            $maxC5 = (float) collect($rows)->pluck('c5')->max();
            $maxC6 = (float) collect($rows)->pluck('c6')->max();
            $maxC7 = (float) collect($rows)->pluck('c7')->max();

            $scored = [];
            foreach ($entries as $pos => $entry) {
                $r = $rows[$pos];
                $c = $entry['raw'];

                if ($count === 1) {
                    $score = 1.0;
                } else {
                    $norm1 = ($r['c1'] > 0 && $minC1 > 0) ? ($minC1 / $r['c1']) : 0.0;
                    $norm2 = $r['c2'] <= 0 ? 1.0 : ($minC2 > 0 ? ($minC2 / $r['c2']) : 0.0);
                    $norm3 = $maxC3 > 0 ? ($r['c3'] / $maxC3) : 1.0;
                    $norm4 = $r['c4'] <= 0 ? 1.0 : ($minC4 > 0 ? ($minC4 / $r['c4']) : 0.0);
                    $norm5 = $maxC5 > 0 ? ($r['c5'] / $maxC5) : 1.0;
                    $norm6 = $maxC6 > 0 ? ($r['c6'] / $maxC6) : 1.0;
                    $norm7 = $maxC7 > 0 ? ($r['c7'] / $maxC7) : 1.0;

                    $score = ($weights['c1'] * $norm1)
                        + ($weights['c2'] * $norm2)
                        + ($weights['c3'] * $norm3)
                        + ($weights['c4'] * $norm4)
                        + ($weights['c5'] * $norm5)
                        + ($weights['c6'] * $norm6)
                        + ($weights['c7'] * $norm7);
                }

                $scored[] = [
                    '_pos'               => $pos,
                    '_raw_score'         => $score,
                    '_unit_price'        => $r['c1'],
                    '_orig_idx'          => $entry['idx'],
                    'batch_id'           => $batchId,
                    'scanned_at'         => now()->format('d M Y H:i'),
                    'group_key'          => $groupKey,
                    'category_label'     => $groupData['label'],
                    'product_name'       => $c['product_name'],
                    'variant'            => $c['variant'] ?? null,
                    'quantity'           => (float) ($c['quantity'] ?? 1),
                    'unit_price'         => (float) ($c['unit_price'] ?? 0),
                    'subtotal'           => (float) ($c['subtotal'] ?? 0),
                    'shipping_cost'      => (float) ($c['shipping_cost'] ?? 0),
                    'discount_voucher'   => (float) ($c['discount_voucher'] ?? 0),
                    'estimated_delivery' => $c['estimated_delivery'] ?? '-',
                    'rating_star'        => (float) ($c['rating_star'] ?? 0),
                    'sold_count'         => (int) ($c['sold_count'] ?? 0),
                    'review_count'       => (int) ($c['review_count'] ?? 0),
                    'saw_score'          => round($score, 4),
                    'is_recommended'     => false,
                ];
            }

            usort($scored, function ($a, $b) {
                $scoreDiff = $b['_raw_score'] <=> $a['_raw_score'];
                if ($scoreDiff !== 0) {
                    return $scoreDiff;
                }
                $priceDiff = $a['_unit_price'] <=> $b['_unit_price'];
                if ($priceDiff !== 0) {
                    return $priceDiff;
                }
                return $a['_orig_idx'] <=> $b['_orig_idx'];
            });

            if (!empty($scored)) {
                $scored[0]['is_recommended'] = true;
                $winnerPos = $scored[0]['_pos'];
                $winnerItem = $entries[$winnerPos]['raw'];
                $winnerItem['saw_score'] = $scored[0]['saw_score'];
                $selectedItems[] = $winnerItem;
            }

            foreach ($scored as $sc) {
                unset($sc['_pos'], $sc['_raw_score'], $sc['_unit_price'], $sc['_orig_idx']);
                $logs[] = $sc;
            }
        }

        return [
            'selected_items' => $selectedItems,
            'candidates_log' => $logs,
        ];
    }

    private function resolveGroupDisplayLabel(string $groupKey, string $productName, array $prRequirements): string
    {
        foreach ($prRequirements as $req) {
            if ($req['key'] === $groupKey) {
                return 'PR: ' . $req['label'];
            }
        }

        if (str_starts_with($groupKey, 'cat_')) {
            return 'Kategori ' . ucfirst(substr($groupKey, 4));
        }

        return $productName;
    }

    private function mergeScanCandidatesIntoNotes(?string $currentNotes, array $newLogs): string
    {
        $cleanNotes = preg_replace('/<!--SAW_CANDIDATES:.*?-->/s', '', (string) $currentNotes);
        $cleanNotes = trim((string) $cleanNotes);

        $existingLogs = [];
        if (preg_match('/<!--SAW_CANDIDATES:(.*?)-->/s', (string) $currentNotes, $m)) {
            $decoded = json_decode($m[1], true);
            if (is_array($decoded)) {
                $existingLogs = $decoded;
            }
        }

        $allLogs = array_merge($existingLogs, $newLogs);
        if (empty($allLogs)) {
            return $cleanNotes;
        }

        $marker = '<!--SAW_CANDIDATES:' . json_encode($allLogs, JSON_UNESCAPED_UNICODE) . '-->';

        return $cleanNotes !== '' ? ($cleanNotes . "\n" . $marker) : $marker;
    }

    private function resolveProductGroupKey(
        string $productName,
        int $fallbackIndex,
        array $prRequirements,
        array &$fallbackTokenGroups = []
    ): string {
        $tokens = $this->tokenizeProductName($productName);
        $category = $this->detectProductCategory($productName);

        $bestReqKey = null;
        $bestOverlap = 0;
        foreach ($prRequirements as $req) {
            if (empty($req['tokens'])) {
                continue;
            }
            $overlap = count(array_intersect($tokens, $req['tokens']));
            if ($overlap > $bestOverlap) {
                $bestOverlap = $overlap;
                $bestReqKey = $req['key'];
            }
        }

        if ($bestReqKey !== null) {
            return $bestReqKey;
        }

        if ($category !== null) {
            foreach ($prRequirements as $req) {
                if (($req['category'] ?? null) === $category) {
                    return $req['key'];
                }
            }
            return 'cat_' . $category;
        }

        $normalizedName = preg_replace('/\s+/', ' ', strtolower(trim($productName)));
        foreach ($fallbackTokenGroups as $existingKey => $existingMeta) {
            if ($normalizedName !== '' && $existingMeta['normalized'] === $normalizedName) {
                return $existingKey;
            }
            if (!empty($tokens) && !empty($existingMeta['tokens'])) {
                $sharedCount = count(array_intersect($tokens, $existingMeta['tokens']));
                $minTokenCount = min(count($tokens), count($existingMeta['tokens']));
                if ($sharedCount >= 2 || ($minTokenCount === 1 && $sharedCount === 1)) {
                    return $existingKey;
                }
            }
        }

        $newKey = 'item_' . $fallbackIndex;
        $fallbackTokenGroups[$newKey] = [
            'normalized' => $normalizedName,
            'tokens'     => $tokens,
        ];

        return $newKey;
    }

    private function detectProductCategory(string $name): ?string
    {
        $lower = strtolower($name);

        $categories = [
            'meja'    => ['meja', 'desk', 'table', 'lesehan'],
            'kursi'   => ['kursi', 'chair', 'stool'],
            'printer' => ['printer', 'ecotank', 'ink tank', 'tinta'],
            'laptop'  => ['laptop', 'notebook', 'macbook'],
            'monitor' => ['monitor', 'display', 'screen'],
            'buku'    => ['buku', 'book', 'notebook', 'agenda'],
            'pulpen'  => ['pulpen', 'bolpoin', 'pen', 'ballpoint', 'spidol', 'pensil'],
            'tas'     => ['tas', 'backpack', 'ransel', 'bag'],
            'kertas'  => ['kertas', 'hvs', 'paper', 'a4', 'f4'],
            'sabun'   => ['sabun', 'detergen', 'deterjen', 'mama lemon', 'sunlight', 'cairan pembersih'],
            'sikat'   => ['gosokan', 'sikat', 'sabut', 'spons', 'kawat cuci'],
            'rompi'   => ['rompi', 'vest'],
        ];

        foreach ($categories as $cat => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) {
                    return $cat;
                }
            }
        }

        return null;
    }

    private function tokenizeProductName(string $name): array
    {
        $clean = preg_replace('/[^a-z0-9\s]/i', ' ', strtolower($name));
        $parts = preg_split('/\s+/', trim((string) $clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $stopWords = [
            'dan', 'untuk', 'dengan', 'yang', 'di', 'ke', 'dari',
            'pcs', 'unit', 'set', 'garansi', 'resmi', 'ori', 'original',
            'cuci', 'piring', 'alat', 'bahan', 'kerja', 'safety', 'pelindung', 'serbaguna',
        ];
        return array_values(array_filter($parts, fn ($w) => strlen($w) >= 3 && !in_array($w, $stopWords, true)));
    }

    private function isNonProductAddOn(string $name): bool
    {
        return (bool) preg_match('/^(proteksi\b|asuransi\b|biaya\s+layanan\b|biaya\s+penanganan\b|ongkos\s+kirim\b)/i', trim($name));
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
            'vendors.*.rating_star'        => 'nullable|numeric|min:0|max:5',
            'vendors.*.sold_count'         => 'nullable',
            'vendors.*.review_count'       => 'nullable',
            'vendors.*.product_url'        => 'nullable|string',
            'vendors.*.notes'              => 'nullable|string',
            'vendors.*.subtotal'           => 'nullable|numeric|min:0',
            'vendors.*.shipping_cost'      => 'nullable|numeric|min:0',
            'vendors.*.discount_voucher'   => 'nullable|numeric|min:0',
            'vendors.*.tax_ppn'            => 'nullable|numeric|min:0',
            'vendors.*.total_before_tax'   => 'nullable|numeric|min:0',
            'vendors.*.tax_note'           => 'nullable|string|max:50',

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

        DB::beginTransaction();
        try {
            if (!empty($validated['budget_type'])) {
                $procurement->update([
                    'budget_type' => $validated['budget_type'],
                ]);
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
                        $qty       = (float) ($item['quantity'] ?? 1);
                        $unitPrice = (float) ($item['unit_price'] ?? 0);
                        $itemSub   = isset($item['subtotal']) && is_numeric($item['subtotal'])
                            ? (float) $item['subtotal']
                            : ($qty * $unitPrice);

                        $itemsSubtotal += $itemSub;
                        $normalizedItems[] = [
                            'product_name' => $item['product_name'],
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
                $totalBeforeTax = $subtotal + $shipping - $discount;
                $totalPrice     = max($totalBeforeTax + $tax, 0.0);

                $criteriaData = [
                    'rating_star'  => $this->parseRatingValue($v['rating_star'] ?? null),
                    'sold_count'   => $this->parseCompactCount($v['sold_count'] ?? null),
                    'review_count' => $this->parseCompactCount($v['review_count'] ?? null),
                ];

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
                        'notes'              => isset($v['notes'])
                            ? $this->mergeScanCandidatesIntoNotes($existingVendor->notes, [])
                            : $existingVendor->notes,
                        'subtotal'           => $subtotal,
                        'shipping_cost'      => $shipping,
                        'discount_voucher'   => $discount,
                        'tax_ppn'            => $tax,
                        'total_before_tax'   => $totalBeforeTax,
                        'total_price'        => $totalPrice,
                        'tax_note'           => $v['tax_note'] ?? $existingVendor->tax_note,
                    ];

                    $this->appendCriteriaToPayload($updatePayload, $existingVendor, $criteriaData);
                    $existingVendor->update($updatePayload);
                    $vendor = $existingVendor;
                } else {
                    $vendorPayload = [
                        'vendor_name'        => $vendorNameTrimmed,
                        'marketplace'        => $v['marketplace'] ?? null,
                        'company_name'       => $v['company_name'] ?? null,
                        'payment_method'     => $v['payment_method'] ?? null,
                        'payment_bank'       => $v['payment_bank'] ?? null,
                        'estimated_delivery' => $v['estimated_delivery'] ?? null,
                        'product_url'        => $v['product_url'] ?? null,
                        'notes'              => $v['notes'] ?? null,
                        'subtotal'           => $subtotal,
                        'shipping_cost'      => $shipping,
                        'discount_voucher'   => $discount,
                        'tax_ppn'            => $tax,
                        'total_before_tax'   => $totalBeforeTax,
                        'total_price'        => $totalPrice,
                        'tax_note'           => $v['tax_note'] ?? null,
                        'sort_order'         => $procurement->vendors()->count() + $i + 1,
                    ];

                    $this->appendCriteriaToPayload($vendorPayload, null, $criteriaData);
                    $vendor = $procurement->vendors()->create($vendorPayload);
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

            $this->autoPickWinner($procurement);
            $this->syncAttachmentsWithSawWinners($procurement);

            DB::commit();

            return redirect()
                ->route('procurement.comparisons.index', ['procurement' => $procurement->id])
                ->with('success', 'Vendor data saved and SAW winner selected automatically.');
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
                Storage::disk('r2')->put($fullPath, file_get_contents($file->getRealPath()));
                return ['path' => $fullPath, 'disk' => 'r2'];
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

        if (!in_array($procurement->status, ['approved', 'revision'], true)) {
            return back()->with('error', 'Winner can only be changed while status is Approved or Revision.');
        }

        if ((float) $vendor->total_price <= 0) {
            return back()->with('error', 'Cannot select a vendor with an invalid total price.');
        }

        DB::transaction(function () use ($procurement, $vendor) {
            $procurement->vendors()->update(['is_winner' => false]);
            $vendor->update(['is_winner' => true]);

            $procurement->update([
                'status' => 'processed',
            ]);
        });

        return back()->with('success', 'Winning vendor selected: ' . $vendor->vendor_name . '. PR is now in Tahap 2.');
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
            $procurement->loadMissing('items');
            $allVendors = $procurement->vendors()->with('items')->get();

            $procurement->vendors()->update(['is_winner' => false]);

            if ($allVendors->isEmpty()) {
                $procurement->unsetRelation('vendors');
                $procurement->unsetRelation('winnerVendor');
                return;
            }

            $hasAnyVendorWithItems = $allVendors->contains(fn ($v) => $v->items->isNotEmpty());
            $hasPrItems = method_exists($procurement, 'items') && $procurement->items->isNotEmpty();

            $anyVendorMatchesStrict = $hasPrItems && $allVendors->contains(function ($v) use ($procurement) {
                return $v->items->isNotEmpty() && $this->vendorCoversPrItems($procurement, $v, true);
            });

            $validVendors = $allVendors->filter(function ($vendor) use ($procurement, $hasAnyVendorWithItems, $anyVendorMatchesStrict) {
                return $this->isVendorOfferValid($procurement, $vendor, $hasAnyVendorWithItems, $anyVendorMatchesStrict);
            })->values();

            if ($validVendors->isEmpty()) {
                $procurement->unsetRelation('vendors');
                $procurement->unsetRelation('winnerVendor');
                return;
            }

            $hasSawScoreCol    = Schema::hasTable('procurement_vendors') && Schema::hasColumn('procurement_vendors', 'saw_score');
            $hasRatingStarCol  = Schema::hasColumn('procurement_vendors', 'rating_star');
            $hasSoldCountCol   = Schema::hasColumn('procurement_vendors', 'sold_count');
            $hasReviewCountCol = Schema::hasColumn('procurement_vendors', 'review_count');

            $scoresByVendorId = $this->calculateSawScores(
                $validVendors,
                $hasRatingStarCol,
                $hasSoldCountCol,
                $hasReviewCountCol
            );

            foreach ($validVendors as $vendor) {
                $computedScore = round((float) ($scoresByVendorId[$vendor->id] ?? 0.0), 4);
                $vendor->setAttribute('saw_score', $computedScore);

                if ($hasSawScoreCol) {
                    $vendor->update(['saw_score' => $computedScore]);
                }
            }

            $winner = $validVendors
                ->sort(function ($a, $b) {
                    $priceA = (float) $a->total_price;
                    $priceB = (float) $b->total_price;

                    if (abs($priceA - $priceB) > 1e-9) {
                        return $priceA <=> $priceB;
                    }

                    $sawA = (float) ($a->saw_score ?? 0.0);
                    $sawB = (float) ($b->saw_score ?? 0.0);

                    if (abs($sawA - $sawB) > 1e-9) {
                        return $sawB <=> $sawA;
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

    private function isVendorOfferValid(
        ProcurementRequest $procurement,
        ProcurementVendor $vendor,
        bool $hasAnyVendorWithItems,
        bool $anyVendorMatchesStrict
    ): bool {
        if (trim((string) $vendor->vendor_name) === '') {
            return false;
        }

        $totalPrice = (float) $vendor->total_price;
        if (!is_finite($totalPrice) || $totalPrice <= 0) {
            return false;
        }

        $hasItems = $vendor->items->isNotEmpty();

        if ($hasItems) {
            $itemsSubtotal = 0.0;
            foreach ($vendor->items as $item) {
                $qty = (float) ($item->quantity ?? 0);
                $unitPrice = (float) ($item->unit_price ?? 0);
                $itemSub = (float) ($item->subtotal ?? 0);

                if ($qty <= 0 || ($unitPrice <= 0 && $itemSub <= 0)) {
                    return false;
                }

                $itemsSubtotal += $itemSub > 0 ? $itemSub : ($qty * $unitPrice);
            }

            if ($itemsSubtotal <= 0) {
                return false;
            }

            if (method_exists($procurement, 'items') && $procurement->items->isNotEmpty()) {
                return $this->vendorCoversPrItems($procurement, $vendor, $anyVendorMatchesStrict);
            }

            return true;
        }

        if (str_contains((string) ($vendor->notes ?? ''), '<!--SAW_CANDIDATES:')) {
            return false;
        }

        $subtotal = (float) ($vendor->subtotal ?? 0);
        $hasExtraCharges = (float) ($vendor->shipping_cost ?? 0) > 0 || (float) ($vendor->tax_ppn ?? 0) > 0;

        if ($subtotal <= 0 && ($hasExtraCharges || $hasAnyVendorWithItems)) {
            return false;
        }

        return true;
    }

    private function vendorCoversPrItems(
        ProcurementRequest $procurement,
        ProcurementVendor $vendor,
        bool $strictMatch
    ): bool {
        $prItems = $procurement->items;
        $vendorItems = $vendor->items->values();

        if ($vendorItems->count() < $prItems->count()) {
            return false;
        }

        if (!$strictMatch) {
            return true;
        }

        $usedVendorIndices = [];
        foreach ($prItems as $prItem) {
            $prName   = (string) ($prItem->item_name ?? $prItem->product_name ?? $prItem->name ?? '');
            $prNorm   = strtolower(trim($prName));
            $prTokens = $this->tokenizeProductName($prName);
            $prCat    = $this->detectProductCategory($prName);

            $bestIdx   = null;
            $bestScore = 0;

            foreach ($vendorItems as $vIdx => $vItem) {
                if (isset($usedVendorIndices[$vIdx])) {
                    continue;
                }

                $vName   = (string) ($vItem->product_name ?? '');
                $vNorm   = strtolower(trim($vName));
                $vTokens = $this->tokenizeProductName($vName);
                $vCat    = $this->detectProductCategory($vName);

                $score = 0;
                if ($prNorm !== '' && $vNorm !== '' && (str_contains($vNorm, $prNorm) || str_contains($prNorm, $vNorm))) {
                    $score += 100;
                }
                if (!empty($prTokens) && !empty($vTokens)) {
                    $score += count(array_intersect($prTokens, $vTokens)) * 10;
                }
                if ($prCat !== null && $prCat === $vCat) {
                    $score += 5;
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestIdx   = $vIdx;
                }
            }

            if ($bestIdx === null) {
                return false;
            }

            $usedVendorIndices[$bestIdx] = true;
        }

        return true;
    }

    private function calculateSawScores(
        $vendors,
        bool $hasRatingStarCol,
        bool $hasSoldCountCol,
        bool $hasReviewCountCol
    ): array {
        if ($vendors->count() === 1) {
            $single = $vendors->first();
            return [$single->id => 1.0];
        }

        $weights = [
            'c1' => 0.25,
            'c2' => 0.10,
            'c3' => 0.10,
            'c4' => 0.15,
            'c5' => 0.15,
            'c6' => 0.15,
            'c7' => 0.10,
        ];

        $matrix = [];
        foreach ($vendors as $vendor) {
            $matrix[$vendor->id] = [
                'c1' => max((float) $vendor->total_price, 0.0),
                'c2' => max((float) $vendor->shipping_cost, 0.0),
                'c3' => max((float) $vendor->discount_voucher, 0.0),
                'c4' => $this->extractDeliveryDays($vendor->estimated_delivery),
                'c5' => $hasRatingStarCol
                    ? ((float) ($vendor->rating_star ?? 0) > 0 ? (float) $vendor->rating_star : (float) ($vendor->saw_rating ?? 0))
                    : (float) ($vendor->saw_rating ?? 0),
                'c6' => $hasSoldCountCol ? max((float) ($vendor->sold_count ?? 0), 0.0) : 0.0,
                'c7' => $hasReviewCountCol ? max((float) ($vendor->review_count ?? 0), 0.0) : 0.0,
            ];
        }

        $minC1 = collect($matrix)->pluck('c1')->filter(fn ($v) => $v > 0)->min() ?? 0.0;
        $minC2 = collect($matrix)->pluck('c2')->filter(fn ($v) => $v > 0)->min() ?? 0.0;
        $maxC3 = (float) collect($matrix)->pluck('c3')->max();
        $minC4 = collect($matrix)->pluck('c4')->filter(fn ($v) => $v > 0)->min() ?? 0.0;
        $maxC5 = (float) collect($matrix)->pluck('c5')->max();
        $maxC6 = (float) collect($matrix)->pluck('c6')->max();
        $maxC7 = (float) collect($matrix)->pluck('c7')->max();

        $scores = [];
        foreach ($vendors as $vendor) {
            $row = $matrix[$vendor->id];

            $r1 = ($row['c1'] > 0 && $minC1 > 0) ? ($minC1 / $row['c1']) : 0.0;
            $r2 = $row['c2'] <= 0 ? 1.0 : ($minC2 > 0 ? ($minC2 / $row['c2']) : 0.0);
            $r3 = $maxC3 > 0 ? ($row['c3'] / $maxC3) : 1.0;
            $r4 = $row['c4'] <= 0 ? 1.0 : ($minC4 > 0 ? ($minC4 / $row['c4']) : 0.0);
            $r5 = $maxC5 > 0 ? ($row['c5'] / $maxC5) : 1.0;
            $r6 = $maxC6 > 0 ? ($row['c6'] / $maxC6) : 1.0;
            $r7 = $maxC7 > 0 ? ($row['c7'] / $maxC7) : 1.0;

            $scores[$vendor->id] = ($weights['c1'] * $r1)
                + ($weights['c2'] * $r2)
                + ($weights['c3'] * $r3)
                + ($weights['c4'] * $r4)
                + ($weights['c5'] * $r5)
                + ($weights['c6'] * $r6)
                + ($weights['c7'] * $r7);
        }

        return $scores;
    }

    private function extractCriteriaFromAiEntry(array $entry): array
    {
        $candidates = [$entry];

        foreach (['product', 'store', 'shop', 'vendor', 'meta', 'details'] as $nestedKey) {
            if (!empty($entry[$nestedKey]) && is_array($entry[$nestedKey])) {
                $candidates[] = $entry[$nestedKey];
            }
        }

        if (!empty($entry['items']) && is_array($entry['items'])) {
            foreach ($entry['items'] as $it) {
                if (is_array($it)) {
                    $candidates[] = $it;
                }
            }
        }

        $ratingStar  = 0.0;
        $soldCount   = 0;
        $reviewCount = 0;
        $estDelivery = '';

        $ratingKeys   = ['rating_star', 'star_rating', 'rating', 'stars', 'bintang', 'product_rating'];
        $soldKeys     = ['sold_count', 'sold', 'total_sold', 'items_sold', 'terjual', 'jumlah_terjual'];
        $reviewKeys   = ['review_count', 'reviews', 'total_reviews', 'rating_count', 'penilaian', 'ulasan', 'jumlah_penilaian'];
        $deliveryKeys = ['estimated_delivery', 'delivery_estimate', 'shipping_estimate', 'pengiriman', 'estimasi_pengiriman', 'eta'];

        foreach ($candidates as $src) {
            foreach ($ratingKeys as $k) {
                if (array_key_exists($k, $src) && $src[$k] !== null && $src[$k] !== '') {
                    $val = $this->parseRatingValue($src[$k]);
                    if ($val > $ratingStar) {
                        $ratingStar = $val;
                    }
                }
            }

            foreach ($soldKeys as $k) {
                if (array_key_exists($k, $src) && $src[$k] !== null && $src[$k] !== '') {
                    $val = $this->parseCompactCount($src[$k]);
                    if ($val > $soldCount) {
                        $soldCount = $val;
                    }
                }
            }

            foreach ($reviewKeys as $k) {
                if (array_key_exists($k, $src) && $src[$k] !== null && $src[$k] !== '') {
                    $val = $this->parseCompactCount($src[$k]);
                    if ($val > $reviewCount) {
                        $reviewCount = $val;
                    }
                }
            }

            if ($estDelivery === '') {
                foreach ($deliveryKeys as $k) {
                    if (!empty($src[$k]) && is_string($src[$k])) {
                        $estDelivery = trim($src[$k]);
                        break;
                    }
                }
            }
        }

        return [
            'rating_star'        => $ratingStar,
            'sold_count'         => $soldCount,
            'review_count'       => $reviewCount,
            'estimated_delivery' => $estDelivery,
        ];
    }

    private function appendCriteriaToPayload(array &$payload, ?ProcurementVendor $existingVendor, array $incoming): void
    {
        $rating  = (float) ($incoming['rating_star'] ?? 0);
        $sold    = (int) ($incoming['sold_count'] ?? 0);
        $reviews = (int) ($incoming['review_count'] ?? 0);

        if (Schema::hasColumn('procurement_vendors', 'rating_star')) {
            $payload['rating_star'] = $rating > 0 ? $rating : (float) ($existingVendor?->rating_star ?? 0);
        }

        if (Schema::hasColumn('procurement_vendors', 'sold_count')) {
            $payload['sold_count'] = $sold > 0 ? $sold : (int) ($existingVendor?->sold_count ?? 0);
        }

        if (Schema::hasColumn('procurement_vendors', 'review_count')) {
            $payload['review_count'] = $reviews > 0 ? $reviews : (int) ($existingVendor?->review_count ?? 0);
        }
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

    private function parseRatingValue(mixed $raw): float
    {
        if ($raw === null || $raw === '') {
            return 0.0;
        }
        if (is_numeric($raw)) {
            return min(max((float) $raw, 0.0), 5.0);
        }
        if (preg_match('/([0-5](?:[.,]\d+)?)/', (string) $raw, $m)) {
            return min(max((float) str_replace(',', '.', $m[1]), 0.0), 5.0);
        }
        return 0.0;
    }

    private function parseCompactCount(mixed $raw): int
    {
        if ($raw === null || $raw === '') {
            return 0;
        }
        if (is_int($raw) || is_float($raw)) {
            return max((int) $raw, 0);
        }

        $str = strtoupper(trim((string) $raw));
        $str = str_replace(['TERJUAL', 'PENILAIAN', 'ULASAN', 'SOLD', 'REVIEWS', '+'], '', $str);
        $str = trim($str);

        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(JT|M|RB|K)?/u', $str, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);
            $suffix = $m[2] ?? '';

            return (int) match ($suffix) {
                'JT', 'M' => round($num * 1_000_000),
                'RB', 'K' => round($num * 1_000),
                default   => round((float) preg_replace('/[^\d]/', '', $m[1])),
            };
        }

        return max((int) preg_replace('/[^\d]/', '', $str), 0);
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