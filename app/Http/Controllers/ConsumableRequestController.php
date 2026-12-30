<?php

namespace App\Http\Controllers;

use App\Models\ConsumableRequest;
use App\Models\Department;
use App\Models\Signer;
use App\Services\WhatsAppService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ConsumableRequestController extends Controller
{
    private function isAdminUser($user): bool
    {
        return $user && (
            $user->hasRole('Super Admin')
            || $user->hasRole('Admin')
            || $user->hasRole('Admin Departemen')
        );
    }

    private function notifyAdminsNewRequest(ConsumableRequest $consumableRequest, bool $isResubmission = false): void
    {
        try {
            $requester = $consumableRequest->user;
            $deptName  = '-';

            if ($requester && !empty($requester->department_id)) {
                $deptName = optional(Department::find($requester->department_id))->name ?? '-';
            }

            $itemsCount = $consumableRequest->items()->count();
            $date       = $consumableRequest->date
                ? \Carbon\Carbon::parse($consumableRequest->date)->format('d M Y')
                : '-';
            $url        = route('consumable-requests.show', $consumableRequest->id);

            $title = $isResubmission
                ? '*Consumable Request Resubmitted (Revision)*'
                : '*New Consumable Request*';

            $intro = $isResubmission
                ? 'A revised consumable request has been resubmitted and requires your review.'
                : 'A new consumable request has been submitted and requires your review.';

            $message = implode("\n", [
                $title,
                $intro,
                '',
                '• Request No  : #' . $consumableRequest->id,
                '• Date        : ' . $date,
                '• Request By  : ' . ($requester->name ?? $consumableRequest->request_by ?? '-'),
                '• Department  : ' . $deptName,
                '• Subject     : ' . ($consumableRequest->subject ?? '-'),
                '• Total Items : ' . $itemsCount,
                '',
                'View Details:',
                $url,
            ]);

            $result = app(WhatsAppService::class)->sendToAdmins($message, ['Super Admin', 'Admin']);

            Log::info('Consumable Request WhatsApp notification result', [
                'request_id' => $consumableRequest->id,
                'result'     => $result,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to send WhatsApp notification for Consumable Request: ' . $e->getMessage(), [
                'request_id' => $consumableRequest->id ?? null,
                'exception'  => $e,
            ]);
        }
    }

    public function index(Request $request)
    {
        $user = auth()->user();

        $query = ConsumableRequest::with(['items', 'user']);

        if ($user->hasRole('Super Admin') || $user->hasRole('Admin')) {
            // see all
        } elseif ($user->hasRole('Admin Departemen')) {
            $query->whereHas('user', function ($q) use ($user) {
                $q->where('department_id', $user->department_id);
            });
        } else {
            abort(403, 'Unauthorized action.');
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $numericId = (int) ltrim(ltrim($search, '#'), '0');

            $query->where(function ($q) use ($search, $numericId) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhere('request_by', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%");
                    });

                if ($numericId > 0) {
                    $q->orWhere('id', $numericId);
                }
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->input('end_date'));
        }

        $requests = $query->latest()->paginate(15)->withQueryString();

        return view('consumable-requests.index', compact('requests'));
    }

    public function create()
    {
        return view('consumable-requests.create', $this->formData());
    }

    public function createForm()
    {
        return view('consumable-requests._form', $this->formData());
    }

    private function formData(): array
    {
        $signers = collect();

        if (class_exists(Signer::class) && Schema::hasTable('signers')) {
            $signers = Signer::query()
                ->when(
                    Schema::hasColumn('signers', 'is_active'),
                    fn ($q) => $q->where('is_active', true)
                )
                ->orderBy('name')
                ->get();
        }

        return [
            'departments' => Department::orderBy('name')->pluck('name'),
            'signers'     => $signers,
        ];
    }

    private function buildSpecsString(array $itemData): ?string
    {
        if (!empty($itemData['spec_labels']) && is_array($itemData['spec_labels'])) {
            $values = is_array($itemData['spec_values'] ?? null) ? $itemData['spec_values'] : [];
            $lines = [];

            foreach ($itemData['spec_labels'] as $idx => $label) {
                $cleanLabel = trim((string) $label);
                $cleanVal = trim((string) ($values[$idx] ?? ''));

                if ($cleanLabel !== '' && $cleanVal !== '') {
                    $lines[] = "{$cleanLabel}: {$cleanVal}";
                } elseif ($cleanVal !== '') {
                    $lines[] = $cleanVal;
                }
            }

            if (!empty($lines)) {
                return implode("\n", $lines);
            }
        }

        $rawSpecs = trim((string) ($itemData['specs'] ?? ''));
        return $rawSpecs !== '' ? $rawSpecs : null;
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date'            => 'required|date',
            'subject'         => 'required|string|max:255',
            'general_note'    => 'nullable|string|max:255',
            'request_by'      => 'nullable|string|max:255',
            'approved_by'     => 'nullable|string|max:255',
            'verified_by'     => 'nullable|string|max:255',

            'items'                 => 'required|array|min:1',
            'items.*.item_name'     => 'required|string|max:255',
            'items.*.brand'         => 'nullable|string|max:255',
            'items.*.type'          => 'nullable|string|max:255',
            'items.*.model'         => 'nullable|string|max:255',
            'items.*.capacity'      => 'nullable|string|max:255',
            'items.*.specs'         => 'nullable|string',
            'items.*.spec_labels'   => 'nullable|array',
            'items.*.spec_values'   => 'nullable|array',
            'items.*.purpose_1'     => 'required|string',
            'items.*.purpose_2'     => 'required|string',
            'items.*.purpose_3'     => 'required|string',
            'items.*.quantity'      => 'required|numeric|min:0.01',
            'items.*.unit'          => 'required|string|max:50',
            'items.*.picture'       => 'nullable|image|max:2048',
        ]);

        try {
            $consumableRequest = DB::transaction(function () use ($request, $validated) {
                $createdRequest = ConsumableRequest::create([
                    'user_id'      => auth()->id(),
                    'date'         => $validated['date'],
                    'subject'      => $validated['subject'],
                    'general_note' => $validated['general_note'] ?? null,
                    'request_by'   => $validated['request_by'] ?? null,
                    'approved_by'  => $validated['approved_by'] ?? null,
                    'verified_by'  => $validated['verified_by'] ?? null,
                    'status'       => 'pending',
                ]);

                foreach ($request->items as $index => $itemData) {
                    $picturePath = null;
                    if ($request->hasFile("items.{$index}.picture")) {
                        $pic = $request->file("items.{$index}.picture");
                        $picName = time() . '_' . $index . '_' . preg_replace('/\s+/', '_', $pic->getClientOriginalName());
                        $picturePath = $pic->storeAs('attachments/consumable-items', $picName, 'r2');
                    }

                    $createdRequest->items()->create([
                        'item_name' => $itemData['item_name'],
                        'brand'     => $itemData['brand'] ?? null,
                        'type'      => $itemData['type'] ?? null,
                        'model'     => $itemData['model'] ?? null,
                        'capacity'  => $itemData['capacity'] ?? null,
                        'specs'     => $this->buildSpecsString($itemData),
                        'purpose_1' => $itemData['purpose_1'],
                        'purpose_2' => $itemData['purpose_2'],
                        'purpose_3' => $itemData['purpose_3'],
                        'quantity'  => $itemData['quantity'],
                        'unit'      => $itemData['unit'],
                        'picture'   => $picturePath,
                    ]);
                }

                return $createdRequest;
            });

            $this->notifyAdminsNewRequest($consumableRequest, false);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success'  => true,
                    'message'  => 'Consumable Request created successfully.',
                    'redirect' => route('consumable-requests.show', $consumableRequest),
                ]);
            }

            return redirect()
                ->route('consumable-requests.show', $consumableRequest)
                ->with('success', 'Consumable Request created successfully.');
        } catch (\Throwable $e) {
            Log::error('Failed to save Consumable Request to R2/DB: ' . $e->getMessage(), ['exception' => $e]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'An error occurred while saving data or uploading the file to R2.',
                ], 500);
            }

            return back()->withInput()
                ->with('error', 'An error occurred while saving data or uploading the file to R2.');
        }
    }

    public function show(ConsumableRequest $consumableRequest)
    {
        $user = auth()->user();

        if ($user->hasRole('Super Admin') || $user->hasRole('Admin')) {
            // allowed
        } elseif ($user->hasRole('Admin Departemen')) {
            if (optional($consumableRequest->user)->department_id !== $user->department_id) {
                abort(403, 'Unauthorized action.');
            }
        } elseif ($consumableRequest->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        $consumableRequest->load(['items', 'user']);

        return view('consumable-requests.show', array_merge(
            ['consumableRequest' => $consumableRequest],
            $this->formData()
        ));
    }

    public function edit(ConsumableRequest $consumableRequest)
    {
        $user = auth()->user();

        if ($this->isAdminUser($user)) {
            if ($user->hasRole('Admin Departemen') && optional($consumableRequest->user)->department_id !== $user->department_id) {
                abort(403, 'Unauthorized action.');
            }
        } else {
            if ($consumableRequest->user_id !== auth()->id() || $consumableRequest->status !== 'revision') {
                abort(403, 'Only requests with revision status can be edited.');
            }
        }

        $consumableRequest->load('items');

        return view('consumable-requests.edit', array_merge(
            ['consumableRequest' => $consumableRequest],
            $this->formData()
        ));
    }

    public function update(Request $request, ConsumableRequest $consumableRequest)
    {
        $user = auth()->user();
        $isAdmin = $this->isAdminUser($user);

        if ($isAdmin) {
            if ($user->hasRole('Admin Departemen') && optional($consumableRequest->user)->department_id !== $user->department_id) {
                abort(403, 'Unauthorized action.');
            }
        } else {
            if ($consumableRequest->user_id !== auth()->id() || $consumableRequest->status !== 'revision') {
                abort(403, 'Only requests with revision status can be updated.');
            }
        }

        $validated = $request->validate([
            'date'            => 'required|date',
            'subject'         => 'required|string|max:255',
            'general_note'    => 'nullable|string|max:255',
            'request_by'      => 'nullable|string|max:255',
            'approved_by'     => 'nullable|string|max:255',
            'verified_by'     => 'nullable|string|max:255',

            'items'                     => 'required|array|min:1',
            'items.*.existing_picture'  => 'nullable|string|max:500',
            'items.*.item_name'         => 'required|string|max:255',
            'items.*.brand'             => 'nullable|string|max:255',
            'items.*.type'              => 'nullable|string|max:255',
            'items.*.model'             => 'nullable|string|max:255',
            'items.*.capacity'          => 'nullable|string|max:255',
            'items.*.specs'             => 'nullable|string',
            'items.*.spec_labels'       => 'nullable|array',
            'items.*.spec_values'       => 'nullable|array',
            'items.*.purpose_1'         => 'required|string',
            'items.*.purpose_2'         => 'required|string',
            'items.*.purpose_3'         => 'required|string',
            'items.*.quantity'          => 'required|numeric|min:0.01',
            'items.*.unit'              => 'required|string|max:50',
            'items.*.picture'           => 'nullable|image|max:2048',
        ]);

        try {
            DB::transaction(function () use ($request, $validated, $consumableRequest, $isAdmin) {
                $oldPictures = $consumableRequest->items->pluck('picture')->filter()->values()->all();
                $keptPictures = [];

                $updatePayload = [
                    'date'         => $validated['date'],
                    'subject'      => $validated['subject'],
                    'general_note' => $validated['general_note'] ?? null,
                    'request_by'   => $validated['request_by'] ?? null,
                    'approved_by'  => $validated['approved_by'] ?? null,
                    'verified_by'  => $validated['verified_by'] ?? null,
                ];

                if (!$isAdmin) {
                    $updatePayload['status'] = 'pending';
                    $updatePayload['revision_note'] = null;
                    $updatePayload['revision_requested_at'] = null;
                }

                $consumableRequest->update($updatePayload);
                $consumableRequest->items()->delete();

                foreach ($request->items as $index => $itemData) {
                    $picturePath = $itemData['existing_picture'] ?? null;

                    if ($request->hasFile("items.{$index}.picture")) {
                        $pic = $request->file("items.{$index}.picture");
                        $picName = time() . '_' . $index . '_' . preg_replace('/\s+/', '_', $pic->getClientOriginalName());
                        $picturePath = $pic->storeAs('attachments/consumable-items', $picName, 'r2');
                    } elseif ($picturePath) {
                        $keptPictures[] = $picturePath;
                    }

                    $consumableRequest->items()->create([
                        'item_name' => $itemData['item_name'],
                        'brand'     => $itemData['brand'] ?? null,
                        'type'      => $itemData['type'] ?? null,
                        'model'     => $itemData['model'] ?? null,
                        'capacity'  => $itemData['capacity'] ?? null,
                        'specs'     => $this->buildSpecsString($itemData),
                        'purpose_1' => $itemData['purpose_1'],
                        'purpose_2' => $itemData['purpose_2'],
                        'purpose_3' => $itemData['purpose_3'],
                        'quantity'  => $itemData['quantity'],
                        'unit'      => $itemData['unit'],
                        'picture'   => $picturePath,
                    ]);
                }

                foreach ($oldPictures as $oldPath) {
                    if (!in_array($oldPath, $keptPictures, true) && Storage::disk('r2')->exists($oldPath)) {
                        Storage::disk('r2')->delete($oldPath);
                    }
                }
            });

            if (!$isAdmin) {
                $this->notifyAdminsNewRequest($consumableRequest, true);
            }

            return redirect()
                ->route('consumable-requests.show', $consumableRequest)
                ->with('success', $isAdmin
                    ? 'Consumable Request updated successfully.'
                    : 'Consumable Request updated and resubmitted successfully.');
        } catch (\Throwable $e) {
            Log::error('Failed to update Consumable Request to R2/DB: ' . $e->getMessage(), ['exception' => $e]);

            return back()->withInput()
                ->with('error', 'An error occurred while updating data or uploading the file to R2.');
        }
    }

    public function destroy(ConsumableRequest $consumableRequest)
    {
        if (!auth()->user()->hasRole('Super Admin|Admin')) {
            abort(403, 'Unauthorized action.');
        }

        foreach ($consumableRequest->items as $item) {
            if ($item->picture && Storage::disk('r2')->exists($item->picture)) {
                Storage::disk('r2')->delete($item->picture);
            }
        }

        $consumableRequest->items()->delete();
        $consumableRequest->delete();

        return redirect()->route('consumable-requests.index')
            ->with('success', 'Data deleted successfully.');
    }

    public function print(ConsumableRequest $consumableRequest)
    {
        $user = auth()->user();

        if ($user->hasRole('Super Admin|Admin')) {
            // allowed
        } elseif ($user->hasRole('Admin Departemen')) {
            if (optional($consumableRequest->user)->department_id !== $user->department_id) {
                abort(403, 'Unauthorized action.');
            }
        } elseif ($consumableRequest->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        $consumable = $this->mapToPrintData($consumableRequest);
        return view('consumable-requests.print', compact('consumable'));
    }

    public function pdf(ConsumableRequest $consumableRequest)
    {
        $user = auth()->user();

        if ($user->hasRole('Super Admin|Admin')) {
            // allowed
        } elseif ($user->hasRole('Admin Departemen')) {
            if (optional($consumableRequest->user)->department_id !== $user->department_id) {
                abort(403, 'Unauthorized action.');
            }
        } elseif ($consumableRequest->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        $consumable = $this->mapToPrintData($consumableRequest);
        $pdf = Pdf::loadView('consumable-requests.pdf', compact('consumable'))->setPaper('a4', 'portrait');

        $cleanSubject = preg_replace('/[^A-Za-z0-9_\-]/', '-', $consumableRequest->subject);
        $filename = 'CR-' . $cleanSubject . '-' . time() . '.pdf';
        $folder   = 'consumable_documents/' . date('Y/m');
        $filePath = $folder . '/' . $filename;

        Storage::disk('r2')->put($filePath, $pdf->output());

        return back()->with('success', 'PDF file successfully saved to R2.');
    }

    public function updateStatus(Request $request, ConsumableRequest $consumableRequest)
    {
        $user = auth()->user();
        if (!$user->hasRole('Super Admin|Admin') && !$user->hasRole('Admin Departemen')) {
            abort(403, 'Unauthorized action.');
        }

        if ($user->hasRole('Admin Departemen') && optional($consumableRequest->user)->department_id !== $user->department_id) {
            abort(403, 'You are not authorized to process requests from other departments.');
        }

        $validated = $request->validate([
            'status'        => 'required|in:approved,rejected,revision,pending',
            'revision_note' => 'required_if:status,revision|nullable|string|max:2000',
        ], [
            'revision_note.required_if' => 'Revision note is required when selecting the Revision status.',
            'revision_note.max'         => 'Revision note maximum 2000 characters.',
        ]);

        $payload = ['status' => $validated['status']];

        if ($validated['status'] === 'revision') {
            $payload['revision_note']         = $validated['revision_note'];
            $payload['revision_requested_at'] = now();
        } else {
            $payload['revision_note']         = null;
            $payload['revision_requested_at'] = null;
        }

        $consumableRequest->update($payload);

        $messages = [
            'approved' => 'Request has been approved.',
            'rejected' => 'Request has been rejected.',
            'revision' => 'Request has been returned for revision. Note has been sent to the applicant.',
            'pending'  => 'Request status has been returned to pending.',
        ];

        return back()->with('success', $messages[$validated['status']] ?? 'Status successfully updated.');
    }

    public function approve(Request $request, ConsumableRequest $consumableRequest)
    {
        $request->merge(['status' => 'approved']);
        return $this->updateStatus($request, $consumableRequest);
    }

    public function reject(Request $request, ConsumableRequest $consumableRequest)
    {
        $request->merge(['status' => 'rejected']);
        return $this->updateStatus($request, $consumableRequest);
    }

    public function myRequests()
    {
        $user = auth()->user();

        if ($user->hasRole('Super Admin|Admin')) {
            $requests = ConsumableRequest::with(['items', 'user'])
                ->latest()
                ->paginate(15);

            return view('consumable-requests.index', compact('requests'));
        }

        $requests = ConsumableRequest::where('user_id', $user->id)
            ->with(['items'])
            ->latest()
            ->paginate(15);

        return view('consumable-requests.my-index', compact('requests'));
    }

    private function mapToPrintData(ConsumableRequest $model): array
    {
        return [
            'no'          => $model->id,
            'date'        => \Carbon\Carbon::parse($model->date)->format('d/m/Y'),
            'description' => $model->subject,
            'notes'       => $model->general_note,
            'status'      => $model->status,

            'purchase_items' => $model->items->map(function ($item) {
                $requirement = collect([
                    "1. Why do you want to purchase it? :\n" . ($item->purpose_1 ?? '-'),
                    "2. Which process or activity will the item support? :\n" . ($item->purpose_2 ?? '-'),
                    "3. What operational or financial efficiency will be gained? :\n" . ($item->purpose_3 ?? '-'),
                ])->implode("\n\n");

                return [
                    'item_name'    => $item->item_name,
                    'brand'        => $item->brand,
                    'type'         => $item->type,
                    'model'        => $item->model,
                    'capacity'     => $item->capacity,
                    'specs'        => $item->specs,
                    'item_details' => $item->item_details,
                    'requirement'  => $requirement,
                    'quantity'     => $item->quantity,
                    'unit'         => $item->unit,
                    'picture'      => $item->picture,
                ];
            })->toArray(),

            'request_by'  => $model->request_by,
            'approved_by' => $model->approved_by,
            'verified_by' => $model->verified_by,
        ];
    }

    public function consolidationIndex()
    {
        $user = auth()->user();

        if ($user->hasRole('Super Admin|Admin')) {
            $approvedRequests = ConsumableRequest::where('status', 'approved')
                ->whereNull('pr_generated_at')
                ->with('items')
                ->get();
        } elseif ($user->hasRole('Admin Departemen')) {
            $approvedRequests = ConsumableRequest::where('status', 'approved')
                ->whereNull('pr_generated_at')
                ->whereHas('user', function ($q) use ($user) {
                    $q->where('department_id', $user->department_id);
                })
                ->with('items')
                ->get();
        } else {
            abort(403, 'Unauthorized action.');
        }

        return view('consumable-requests.consolidation', compact('approvedRequests'));
    }

    public function generatePR(Request $request)
    {
        $request->validate([
            'request_ids'   => 'required|array',
            'request_ids.*' => 'exists:consumable_requests,id',
        ]);

        ConsumableRequest::whereIn('id', $request->request_ids)->update([
            'status'          => 'pr_created',
            'pr_generated_at' => now(),
        ]);

        return redirect()->route('purchase-requisitions.index')
            ->with('success', 'Successfully consolidated Consumable Requests into Purchase Requisition (PR).');
    }

    private function buildSingleItemRequiredSpec(array $item): string
    {
        $lines = [];

        if (!empty($item['item_name'])) {
            $lines[] = trim((string) $item['item_name']);
        }
        if (!empty($item['brand'])) {
            $lines[] = 'Brand : ' . trim((string) $item['brand']);
        }
        if (!empty($item['type'])) {
            $lines[] = 'Type : ' . trim((string) $item['type']);
        }
        if (!empty($item['model'])) {
            $lines[] = 'Model : ' . trim((string) $item['model']);
        }
        if (!empty($item['capacity'])) {
            $lines[] = 'Capacity : ' . trim((string) $item['capacity']);
        }

        if (!empty($item['specs'])) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $item['specs']) as $specLine) {
                $specLine = trim($specLine);
                if ($specLine !== '') {
                    $lines[] = $specLine;
                }
            }
        }

        if (!empty($item['item_requirement_note'])) {
            $lines[] = 'Reason : ' . trim((string) $item['item_requirement_note']);
        }

        return implode("\n", $lines);
    }

    public function processConsolidation(Request $request)
    {
        $user = auth()->user();

        if (!$user->hasRole('Super Admin|Admin')) {
            abort(403, 'Only Super Admin and Main Admin can perform cross-departmental consolidation.');
        }

        $validated = $request->validate([
            'no'              => 'required|string|max:100',
            'target_purchase' => 'nullable|string|max:255',
            'background'      => 'nullable|string',
            'purpose'         => 'nullable|string',
            'required_spec'   => 'nullable|string',
            'request_ids'     => 'required|array|min:1',
            'request_ids.*'   => 'exists:consumable_requests,id',
        ]);

        $consumableRequests = ConsumableRequest::with('items', 'user')
            ->whereIn('id', $validated['request_ids'])
            ->where('status', 'approved')
            ->get();

        if ($consumableRequests->isEmpty()) {
            return back()->with('error', 'No valid approved requests available for consolidation.');
        }

        $itemsPayload = [];

        foreach ($consumableRequests as $cr) {
            foreach ($cr->items as $item) {
                $purposes = collect([
                    $item->purpose_1,
                    $item->purpose_2,
                    $item->purpose_3,
                ])->filter()->implode(' | ');

                $itemsPayload[] = [
                    'item_name'                  => $item->item_name,
                    'brand'                      => $item->brand,
                    'type'                       => $item->type,
                    'model'                      => $item->model,
                    'capacity'                   => $item->capacity,
                    'specs'                      => $item->specs,
                    'item_requirement_note'      => $purposes,
                    'quantity'                   => $item->quantity,
                    'unit'                       => $item->unit,
                    'picture'                    => $item->picture,
                    'consumable_request_item_id' => $item->id,
                    'department_id'              => optional($cr->user)->department_id,
                ];
            }
        }

        $requiredSpec = null;
        if (count($itemsPayload) === 1) {
            $manualSpec   = trim((string) ($validated['required_spec'] ?? ''));
            $requiredSpec = $manualSpec !== ''
                ? $manualSpec
                : $this->buildSingleItemRequiredSpec($itemsPayload[0]);
        }

        $prefillData = [
            'no'              => $validated['no'],
            'target_purchase' => $validated['target_purchase'] ?? null,
            'background'      => $validated['background'] ?: 'Consolidation automatically from ' . $consumableRequests->count() . ' Approved Consumable Requests.',
            'purpose'         => $validated['purpose'] ?: 'Meeting operational consumable needs.',
            'required_spec'   => $requiredSpec,
            'items'           => $itemsPayload,
            'request_ids'     => $validated['request_ids'],
        ];

        session()->flash('prefill_pr_data', $prefillData);

        return redirect()->route('procurement.create')
            ->with('info', 'Data from Consumable Request has been loaded. Please review and complete the PR form below before saving.');
    }
}