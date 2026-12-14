<?php

namespace App\Http\Controllers;

use App\Models\CashAdvance;
use App\Models\ProcurementComparison;
use App\Models\ProcurementComparisonAttachment;
use App\Models\ProcurementRequest;
use App\Models\ProcurementVendor;
use App\Services\GeminiVisionService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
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

    private function isDraftNumber(?string $number): bool
    {
        $val = strtoupper(trim((string) $number));
        return $val === '' || str_starts_with($val, 'DRAFT-');
    }

    private function findFinalComparison(ProcurementRequest $procurement): ?ProcurementComparison
    {
        return ProcurementComparison::where('procurement_request_id', $procurement->id)
            ->orderByDesc('is_selected')
            ->orderByDesc('id')
            ->first();
    }

    public function index(ProcurementRequest $procurement)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this vendor comparison.');

        $finalRecord   = $this->findFinalComparison($procurement);
        $currentStatus = $finalRecord?->status ?? $procurement->status;

        $allowed = ['approved', 'processed', 'ready_to_print', 'final_approved', 'revision', 'received', 'completed'];
        if (!in_array($currentStatus, $allowed, true)) {
            return redirect()
                ->route('procurement.show', ['procurementRequest' => $procurement->id])
                ->with('error', 'Vendor Comparison can only be accessed after the PR is approved.');
        }

        $relations = ['vendors.items', 'winnerVendor', 'finalComparison'];
        if (method_exists($procurement, 'attachments')) {
            $relations[] = 'attachments';
        }

        $procurement->load($relations);

        return view('procurement.comparison.index', compact('procurement'));
    }

    public function printEvidence(ProcurementRequest $procurement)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this evidence.');

        $relations = ['vendors', 'winnerVendor', 'finalComparison'];
        if (method_exists($procurement, 'attachments')) {
            $relations[] = 'attachments';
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
        if (in_array($finalRecord?->status, ['final_approved', 'received', 'completed'], true) && $finalRecord?->final_number) {
            return redirect()
                ->route('procurement.pdf.final', ['procurementRequest' => $procurement->id])
                ->with('info', 'Final PR already exists and validated.');
        }

        $procurement->load('winnerVendor.items', 'department');
        $suggestedFinalNumber = ($finalRecord?->final_number && !$this->isDraftNumber($finalRecord->final_number))
            ? $finalRecord->final_number
            : $this->generateFinalNumber($procurement);

        return view('procurement.comparison.create-final-pr', compact('procurement', 'suggestedFinalNumber'));
    }

    private function generateFinalNumber(ProcurementRequest $procurement): string
    {
        $bulanRomawi = $this->getRomawi((int) date('n'));
        $tahun       = date('Y');
        $prCode      = $procurement->no ? preg_replace('/^[0-9]+\/PR\//', '', $procurement->no) : 'OPS/PICT';

        $lastFinal = ProcurementComparison::whereNotNull('final_number')
            ->where('final_number', 'like', "%/PR/{$prCode}-%")
            ->orderBy('id', 'desc')
            ->first();

        if ($lastFinal && $lastFinal->final_number && !$this->isDraftNumber($lastFinal->final_number)) {
            $lastNumber = (int) substr($lastFinal->final_number, 0, 2);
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

        DB::beginTransaction();
        try {
            $procurement->update([
                'description' => $validated['final_description'],
                'request_by'  => $validated['request_by'],
                'division'    => $validated['division'],
                'prepared_by' => $validated['prepared_by'],
                'status'      => 'processed',
            ]);

            ProcurementComparison::where('procurement_request_id', $procurement->id)
                ->update(['is_selected' => 0]);

            $finalData = ProcurementComparison::firstOrNew([
                'procurement_request_id' => $procurement->id,
                'vendor_name'            => $procurement->winnerVendor->vendor_name,
            ]);

            $resolvedNumber = ($isAdmin && !empty($validated['final_number']))
                ? trim($validated['final_number'])
                : ($finalData->final_number ?: sprintf('DRAFT-PR2-%s-%04d', now()->format('Ymd'), $procurement->id));

            $finalData->fill([
                'request_date'         => $validated['request_date'],
                'total_price'          => $procurement->winnerVendor->total_price,
                'budget_type'          => $validated['budget_type'],
                'reason_choose_vendor' => $validated['reason_choose_vendor'],
                'accounting_mgr_name'  => $validated['accounting_mgr_name'] ?? null,
                'cfo_name'             => $validated['cfo_name'] ?? null,
                'ceo_name'             => $validated['ceo_name'] ?? null,
                'final_number'         => $resolvedNumber,
                'is_selected'          => 1,
                'status'               => $this->isDraftNumber($resolvedNumber) ? 'draft' : 'ready_to_print',
            ]);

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
                        'notes'                  => 'Otomatis dibuat dari PR: ' . $finalData->final_number,
                    ]);

                    foreach ($procurement->winnerVendor->items as $item) {
                        $ca->items()->create([
                            'item_description' => $item->product_name,
                            'qty'              => $item->quantity,
                            'unit'             => 'Pcs',
                            'price'            => $item->unit_price,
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
                ->with('success', 'Final PR saved.');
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
            $admins = \App\Models\User::role(['Super Admin', 'Admin'])->get();

            foreach ($admins as $admin) {
                if (!empty($admin->phone_number)) {
                    $wa->send(
                        $admin->phone_number,
                        "Halo {$admin->name}, ada *PR Final baru*:\n\nNo: {$prNo}\nDept: " . ($procurement->division ?? '-') . "\nTotal: Rp " . number_format((float) $finalData->total_price, 0, ',', '.')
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
            $statusLabel = $this->isDraftNumber($prNo) ? 'Draft' : 'Ready to Print';

            $wa->send(
                $user->phone_number,
                "Halo *{$user->name}*,\n\nPR Final untuk pengajuan Anda telah dibuat.\nNo PR Final: `{$prNo}`\nStatus: *{$statusLabel}*"
            );
        } catch (Throwable $e) {
            Log::warning('WhatsApp notify user (Final PR) failed for PR #' . $procurement->id . ': ' . $e->getMessage());
        }
    }

    public function updateFinalNumber(Request $request, ProcurementRequest $procurement)
    {
        if (!auth()->user()?->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Only Admin can edit the Final PR Number.');
        }

        $fullNumber = $request->input('no_prefix') . '/PR/' . $request->input('no_suffix');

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
        $resolvedFinalNumber = trim((string) ($comparison?->final_number ?? ''));

        if (!$comparison || $resolvedFinalNumber === '' || $this->isDraftNumber($resolvedFinalNumber)) {
            return back()->with('error', 'Nomor Final PR resmi belum diisi.');
        }

        $comparison->update([
            'final_number' => $resolvedFinalNumber,
            'is_selected'  => 1,
            'status'       => 'final_approved',
        ]);

        return back()->with('success', 'Final PR divalidasi (Final Approved). Siap diproses ke PO.');
    }

    public function selectVendor(ProcurementRequest $procurement, ProcurementVendor $vendor)
    {
        $this->authorizeProcurementAccess($procurement, 'You do not have access to this PR.');

        if ((int) $vendor->procurement_request_id !== (int) $procurement->id) {
            abort(404);
        }

        if ($procurement->status === 'rejected') {
            return back()->with('error', 'Winner cannot be changed for a rejected PR.');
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

    private function authorizeProcurementAccess(ProcurementRequest $procurement, string $message): void
    {
        $user = auth()->user();

        if (!$user || $user->hasAnyRole(['Super Admin', 'Admin'])) {
            return;
        }

        if ($user->hasRole('Admin Departemen') && $procurement->department_id !== $user->department_id) {
            abort(403, $message);
        }

        if (!$user->hasRole('Admin Departemen') && $procurement->user_id !== $user->id) {
            abort(403, $message);
        }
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