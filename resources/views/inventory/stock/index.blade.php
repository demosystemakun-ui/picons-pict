@extends('layouts.app')

@section('title', 'Inventory Stock by Department')
@section('page-title', 'Department Stock')

@section('content')
@php
    $user        = auth()->user();
    $isSuper     = $user->hasRole('Super Admin');
    $isAdmin     = $user->hasAnyRole(['Super Admin', 'Admin']);
    $field       = 'rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm';
    $label       = 'block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1';
    $btn         = 'inline-flex items-center gap-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3.5 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700';
    $primary     = 'inline-flex items-center gap-2 rounded-md bg-slate-900 dark:bg-white px-4 py-2 text-sm font-medium text-white dark:text-slate-900';
    $small       = 'inline-flex items-center gap-1 rounded border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-2.5 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50';
    $th          = 'px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider';
    $overlay     = 'fixed inset-0 z-50 hidden overflow-y-auto';
    $card        = 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white rounded-xl w-full p-6 shadow-xl border border-gray-200 dark:border-gray-700';
    $r2Base      = rtrim((string) (config('filesystems.disks.r2.url') ?: env('R2_PUBLIC_URL', '')), '/');
@endphp

<div class="max-w-7xl mx-auto space-y-6 pb-12">

    @if($errors->any())
        <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">Changes not saved: {{ $errors->first() }}</div>
    @endif

    {{-- HEADER --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900 dark:text-white">Department Stock</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                @if($isSuper)
                    Monitor physical stock availability across all departments.
                @elseif($isAdmin)
                    Showing stock for all departments.
                @else
                    Showing stock for the <b>{{ $user->department->name ?? 'your' }}</b> department.
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($isAdmin)
                <button type="button" onclick="openImportModal()" class="{{ $btn }}"><i data-lucide="upload" class="w-4 h-4"></i> Import</button>
            @endif
            <button type="button" onclick="toggleModal('exportModal', true)" class="{{ $btn }}"><i data-lucide="file-down" class="w-4 h-4"></i> Export</button>
            @if(!empty($qrDepartmentId))
                <a href="{{ route('inventory.department.print-qr', $qrDepartmentId) }}" target="_blank" class="{{ $btn }}"><i data-lucide="qr-code" class="w-4 h-4"></i> Print Cabinet QR</a>
            @endif
            @if($isSuper)
                <a href="{{ route('inventory.stock.create') }}" class="{{ $primary }}"><i data-lucide="plus" class="w-4 h-4"></i> Add Stock</a>
            @endif
        </div>
    </div>

    {{-- FILTER --}}
    <form method="GET" action="{{ route('inventory.stock.index') }}" class="flex flex-wrap items-center gap-3 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-4 shadow-sm">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search item name..." onchange="this.form.submit()" class="w-full sm:w-64 {{ $field }}">

        <select name="period_type" onchange="this.form.submit()" class="w-full sm:w-36 {{ $field }}">
            <option value="all" @selected(request('period_type', 'all') == 'all')>All Time</option>
            <option value="daily" @selected(request('period_type') == 'daily')>Today</option>
            <option value="monthly" @selected(request('period_type') == 'monthly')>This Month</option>
            <option value="yearly" @selected(request('period_type') == 'yearly')>This Year</option>
        </select>

        @if(request('period_type') == 'monthly')
            <input type="month" name="period_value" value="{{ request('period_value', now()->format('Y-m')) }}" onchange="this.form.submit()" class="w-full sm:w-auto {{ $field }}">
        @elseif(request('period_type') == 'yearly')
            <select name="period_value" onchange="this.form.submit()" class="w-full sm:w-28 {{ $field }}">
                @for($y = date('Y'); $y >= date('Y') - 5; $y--)
                    <option value="{{ $y }}" @selected(request('period_value', date('Y')) == $y)>{{ $y }}</option>
                @endfor
            </select>
        @elseif(request('period_type') == 'daily')
            <input type="date" name="period_value" value="{{ request('period_value', now()->format('Y-m-d')) }}" onchange="this.form.submit()" class="w-full sm:w-auto {{ $field }}">
        @endif

        <select name="stock_status" onchange="this.form.submit()" class="w-full sm:w-52 {{ $field }}">
            <option value="">All Statuses ({{ $stats['all'] ?? 0 }})</option>
            @foreach(['out' => 'Out of stock', 'critical' => 'Critical ≤2', 'low' => 'Low ≤5', 'available' => 'Available >5'] as $key => $text)
                <option value="{{ $key }}" @selected(request('stock_status') == $key)>{{ $text }} ({{ $stats[$key] ?? 0 }})</option>
            @endforeach
        </select>

        @if($isSuper)
            <select name="group" onchange="this.form.submit()" class="w-full sm:w-60 {{ $field }}">
                <option value="">All Departments</option>
                @foreach($groupOptions as $opt)
                    <option value="{{ $opt['key'] }}" @selected(($selectedGroup ?? '') === $opt['key'])>{{ $opt['label'] }} ({{ $opt['count'] }})</option>
                @endforeach
            </select>
        @endif

        @if(request()->hasAny(['group', 'department_id', 'period_value', 'period_type', 'search', 'stock_status']))
            <a href="{{ route('inventory.stock.index') }}" class="p-1.5 text-gray-400 hover:text-red-600" title="Reset filter"><i data-lucide="x" class="w-5 h-5"></i></a>
        @endif
    </form>

    {{-- TABEL --}}
    <div id="stock-table" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm whitespace-nowrap">
                <thead class="bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="{{ $th }}">Department</th>
                        <th class="{{ $th }}">Item Name</th>
                        <th class="{{ $th }} text-center">Initial Stock</th>
                        <th class="{{ $th }} text-center">In</th>
                        <th class="{{ $th }} text-center">Used</th>
                        <th class="{{ $th }} text-center">Remaining</th>
                        <th class="{{ $th }} text-right">Last Updated</th>
                        <th class="{{ $th }} text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-gray-900 dark:text-white">
                    @forelse($stocks as $stock)
                        @php
                            $used     = (int) ($stock->used_stock ?? 0);
                            $in       = (int) ($stock->in_stock ?? 0);
                            $current  = (int) $stock->stock;
                            $initial  = max(0, $current + $used - $in);
                            $isOffice = strtolower($stock->department->name ?? '') === 'office';
                            $canUse   = $current > 0 && ($isAdmin || $isOffice || (int) $stock->department_id === (int) $user->department_id);
                            $badge    = $current <= 2 ? 'bg-red-50 text-red-700 border-red-200'
                                      : ($current <= 5 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200');
                            $rawImg   = trim((string) ($stock->item->image ?? $stock->item->image_path ?? $stock->item->image_url ?? ''));
                            $itemImg  = $rawImg === '' ? ''
                                      : (\Illuminate\Support\Str::startsWith($rawImg, ['http://', 'https://', '/'])
                                          ? $rawImg
                                          : ($r2Base !== '' ? $r2Base . '/' . ltrim($rawImg, '/') : \Illuminate\Support\Facades\Storage::disk('r2')->url($rawImg)));
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ $stock->department->name ?? '-' }}</div>
                                @if($isOffice)
                                    <span class="rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700">PUBLIC</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if($itemImg)
                                        <img src="{{ $itemImg }}" alt="{{ $stock->item->item_name ?? '' }}"
                                             class="h-9 w-9 rounded-md object-cover border border-gray-200 dark:border-gray-700 shrink-0">
                                    @else
                                        <div class="h-9 w-9 rounded-md border border-dashed border-gray-300 dark:border-gray-600 flex items-center justify-center text-[10px] text-gray-400 shrink-0">
                                            IMG
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-medium max-w-[220px] truncate">{{ $stock->item->item_name ?? '-' }}</div>
                                        <div class="text-xs text-gray-500 font-mono mt-0.5">{{ $stock->item->item_code ?? '-' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center font-medium">{{ $initial }}</td>
                            <td class="px-4 py-3 text-center font-medium {{ $in > 0 ? 'text-emerald-600' : 'text-gray-400' }}">{{ $in > 0 ? '+' . $in : 0 }}</td>
                            <td class="px-4 py-3 text-center font-medium text-amber-600">{{ $used }}</td>
                            <td class="px-4 py-3 text-center"><span class="rounded-md border px-2 py-0.5 text-xs font-semibold {{ $badge }}">{{ $current }}</span></td>
                            <td class="px-4 py-3 text-right text-xs text-gray-500">{{ $stock->updated_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    @if($isAdmin)
                                        <button type="button" onclick="openInModal(this)" class="{{ $small }}"
                                                data-action="{{ route('inventory.stock.in', $stock->id) }}"
                                                data-name="{{ $stock->item->item_name ?? '' }}">
                                            <i data-lucide="plus" class="w-3.5 h-3.5 text-emerald-500"></i> In
                                        </button>
                                        <button type="button" onclick="openEditStockModal(this)" class="{{ $small }}"
                                                data-action="{{ route('inventory.stock.update-allocation', $stock->id) }}"
                                                data-name="{{ $stock->item->item_name ?? '' }}"
                                                data-code="{{ $stock->item->item_code ?? '' }}"
                                                data-category="{{ $stock->item->category_id ?? '' }}"
                                                data-unit="{{ $stock->item->unit_id ?? '' }}"
                                                data-image="{{ $itemImg }}"
                                                data-dept="{{ $stock->department_id }}"
                                                data-dept-name="{{ $stock->department->name ?? '-' }}"
                                                data-stock="{{ $current }}"
                                                data-used="{{ $used }}"
                                                data-in="{{ $in }}">
                                            <i data-lucide="pencil" class="w-3.5 h-3.5 text-amber-500"></i> Edit
                                        </button>
                                        <form action="{{ route('inventory.stock.destroy', $stock->id) }}" method="POST" class="inline"
                                              data-name="{{ $stock->item->item_name ?? 'this item' }}"
                                              onsubmit="return confirm('Delete stock for ' + this.dataset.name + '?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="{{ $small }}"><i data-lucide="trash-2" class="w-3.5 h-3.5 text-red-500"></i> Delete</button>
                                        </form>
                                    @endif
                                    @if($canUse)
                                        <a href="{{ route('inventory.stock.use.item', $stock->id) }}" class="{{ $small }}"><i data-lucide="minus" class="w-3.5 h-3.5 text-red-500"></i> Use</a>
                                    @endif
                                    <a href="{{ route('inventory.stock.usage-detail', $stock->id) }}" class="{{ $small }}"><i data-lucide="eye" class="w-3.5 h-3.5 text-blue-500"></i> Detail</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-12 text-center text-gray-500">No stock data yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($stocks->hasPages())
            <div class="px-4 py-3 border-t border-gray-200 dark:border-gray-700">{{ $stocks->links() }}</div>
        @endif
    </div>
</div>

@if($isAdmin)
    @include('inventory.stock._import-modal')

    {{-- MODAL BARANG MASUK --}}
    <div id="inModal" class="{{ $overlay }}" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-gray-900/60" onclick="toggleModal('inModal', false)"></div>
        <div class="relative z-10 flex items-center justify-center min-h-full p-4">
            <div class="{{ $card }} max-w-md">
                <h3 class="text-base font-semibold">Add Incoming Stock</h3>
                <p id="inName" class="text-xs text-gray-500 mb-4"></p>
                <form id="inForm" method="POST" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="{{ $label }}">Quantity</label><input type="number" name="quantity" id="inQty" min="1" required class="w-full {{ $field }}"></div>
                        <div><label class="{{ $label }}">Received Date</label><input type="date" name="received_date" value="{{ now()->format('Y-m-d') }}" required class="w-full {{ $field }}"></div>
                    </div>
                    <div><label class="{{ $label }}">Note (optional)</label><input type="text" name="note" maxlength="255" class="w-full {{ $field }}"></div>
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="toggleModal('inModal', false)" class="{{ $btn }}">Cancel</button>
                        <button type="submit" class="{{ $primary }}">Add Stock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- MODAL EDIT --}}
    <div id="editModal" class="{{ $overlay }}" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-gray-900/60" onclick="toggleModal('editModal', false)"></div>
        <div class="relative z-10 flex items-center justify-center min-h-full p-4">
            <div class="{{ $card }} max-w-lg">
                <h3 class="text-base font-semibold mb-4">Edit Item & Stock</h3>
                <form id="editForm" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    @method('PATCH')
                    <div><label class="{{ $label }}">Item Name</label><input type="text" name="item_name" id="editName" required maxlength="255" class="w-full {{ $field }}"></div>
                    <div><label class="{{ $label }}">Item Code</label><input type="text" name="item_code" id="editCode" required maxlength="50" class="w-full {{ $field }}"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $label }}">Category</label>
                            <select name="category_id" id="editCategory" required class="w-full {{ $field }}">
                                <option value="">-- Select --</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="{{ $label }}">Unit</label>
                            <select name="unit_id" id="editUnit" required class="w-full {{ $field }}">
                                <option value="">-- Select --</option>
                                @foreach($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="{{ $label }} mb-0">Item Photo (Upload / Paste Ctrl+V / Drag & Drop / URL)</label>
                            <button type="button" id="editImgClearBtn" onclick="clearEditImage()" class="hidden text-[11px] font-medium text-red-600 hover:underline">
                                Clear Photo
                            </button>
                        </div>

                        <div id="editDropZone"
                             class="rounded-lg border border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/70 dark:bg-gray-900/40 p-3 transition">
                            <div class="flex items-center gap-3">
                                <img id="editImagePreview" src="" alt="Item preview"
                                     class="hidden h-16 w-16 rounded-lg object-cover border border-gray-200 dark:border-gray-700 shrink-0 bg-white">
                                <div id="editImagePlaceholder"
                                     class="h-16 w-16 rounded-lg border border-dashed border-gray-300 dark:border-gray-600 flex items-center justify-center text-[10px] text-gray-400 shrink-0 bg-white dark:bg-gray-900">
                                    No Photo
                                </div>

                                <div class="flex-1 min-w-0 space-y-2">
                                    <input type="file" name="image" id="editImageInput" accept="image/png,image/jpeg,image/webp,image/gif"
                                           class="block w-full text-xs text-gray-500 dark:text-gray-400 file:mr-2.5 file:rounded-md file:border file:border-gray-300 dark:file:border-gray-600 file:bg-white dark:file:bg-gray-800 file:px-2.5 file:py-1 text-xs font-medium file:text-gray-700 dark:file:text-gray-200 hover:file:bg-gray-100">

                                    <input type="text" name="image_url" id="editImageUrl" placeholder="Atau paste / masukkan URL gambar (https://...)"
                                           class="w-full {{ $field }} text-xs">

                                    <div class="flex items-center justify-between text-[11px] text-gray-400">
                                        <span>Klik di sini lalu tekan <kbd class="rounded border border-gray-300 dark:border-gray-600 px-1 py-0.5 font-mono text-[10px]">Ctrl+V</kbd> atau seret file</span>
                                        <span id="editImgSourceBadge" class="font-mono text-[10px] text-slate-500"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="text-xs text-amber-600">Name, photo, code, category, and unit apply to all departments.</p>
                    <div>
                        <label class="{{ $label }}">Inventory Allocation</label>
                        <select name="department_id" id="editDept" required class="w-full {{ $field }}">
                            @foreach($allocationDepartments ?? $departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="{{ $label }}">Initial Stock</label><input type="number" id="editInitial" min="0" required class="w-full {{ $field }}"></div>
                        <div><label class="{{ $label }}">Used</label><input type="number" id="editUsed" readonly class="w-full opacity-60 {{ $field }}"></div>
                        <div><label class="{{ $label }}">Remaining</label><input type="number" name="stock" id="editStock" min="0" required class="w-full {{ $field }}"></div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="toggleModal('editModal', false)" class="{{ $btn }}">Cancel</button>
                        <button type="submit" class="{{ $primary }}">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

{{-- MODAL EXPORT --}}
<div id="exportModal" class="{{ $overlay }}" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60" onclick="toggleModal('exportModal', false)"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="{{ $card }} max-w-md">
            <h3 class="text-base font-semibold">Export Stock Report</h3>
            <p class="text-xs text-gray-500 mb-4">Select the usage date range.</p>
            <form action="{{ route('inventory.stock.export-usage') }}" method="GET" class="space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="{{ $label }}">From</label><input type="date" name="start_date" value="{{ now()->startOfMonth()->format('Y-m-d') }}" required class="w-full {{ $field }}"></div>
                    <div><label class="{{ $label }}">To</label><input type="date" name="end_date" value="{{ now()->format('Y-m-d') }}" required class="w-full {{ $field }}"></div>
                </div>
                @if($isSuper)
                    <div>
                        <label class="{{ $label }}">Department</label>
                        <select name="department_id" class="w-full {{ $field }}">
                            <option value="">All Departments</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="toggleModal('exportModal', false)" class="{{ $btn }}">Cancel</button>
                    <button type="submit" class="{{ $primary }}">Download Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
    const el = id => document.getElementById(id);

    function toggleModal(id, show) {
        el(id)?.classList.toggle('hidden', !show);
        document.body.style.overflow = show ? 'hidden' : '';
    }

    function openInModal(button) {
        el('inForm').reset();
        el('inForm').action = button.dataset.action;
        el('inName').textContent = button.dataset.name;
        toggleModal('inModal', true);
        el('inQty').focus();
    }

    let editIn = 0;

    function renderEditImage(src, badgeText = '') {
        const img = el('editImagePreview');
        const placeholder = el('editImagePlaceholder');
        const clearBtn = el('editImgClearBtn');
        const badge = el('editImgSourceBadge');

        if (badge) badge.textContent = badgeText;

        if (src) {
            if (img) {
                img.src = src;
                img.classList.remove('hidden');
            }
            placeholder?.classList.add('hidden');
            clearBtn?.classList.remove('hidden');
        } else {
            if (img) {
                img.removeAttribute('src');
                img.classList.add('hidden');
            }
            placeholder?.classList.remove('hidden');
            clearBtn?.classList.add('hidden');
        }
    }

    function applyFileToEditInput(file, sourceLabel = 'FILE') {
        if (!file || !file.type.startsWith('image/')) return false;
        const fileInput = el('editImageInput');
        if (fileInput && typeof DataTransfer !== 'undefined') {
            const dt = new DataTransfer();
            dt.items.add(file);
            fileInput.files = dt.files;
        }
        if (el('editImageUrl')) el('editImageUrl').value = '';

        const reader = new FileReader();
        reader.onload = ev => renderEditImage(ev.target?.result || '', sourceLabel);
        reader.readAsDataURL(file);
        return true;
    }

    function clearEditImage() {
        if (el('editImageInput')) el('editImageInput').value = '';
        if (el('editImageUrl')) el('editImageUrl').value = '';
        renderEditImage('', '');
    }

    function openEditStockModal(button) {
        const d = button.dataset;
        editIn = Number(d.in || 0);
        el('editForm').reset();
        el('editForm').action = d.action;
        el('editName').value = d.name || '';
        el('editCode').value = d.code || '';
        el('editCategory').value = d.category || '';
        el('editUnit').value = d.unit || '';

        const existingImg = d.image || '';
        if (el('editImageUrl')) {
            el('editImageUrl').value = /^https?:\/\//i.test(existingImg) ? existingImg : '';
        }
        renderEditImage(existingImg, existingImg ? 'CURRENT' : '');

        const dept = el('editDept');
        dept.querySelectorAll('[data-temp]').forEach(o => o.remove());
        if (![...dept.options].some(o => o.value === d.dept)) {
            const option = new Option(d.deptName, d.dept);
            option.dataset.temp = '1';
            dept.add(option);
        }
        dept.value = d.dept;

        el('editStock').value = d.stock ?? 0;
        el('editUsed').value = d.used ?? 0;
        el('editInitial').value = Math.max(0, Number(d.stock || 0) + Number(d.used || 0) - editIn);
        el('editInitial').min = Math.max(0, Number(d.used || 0) - editIn);
        toggleModal('editModal', true);
    }

    el('editImageInput')?.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (file) applyFileToEditInput(file, 'UPLOAD');
    });

    el('editImageUrl')?.addEventListener('input', function () {
        const url = this.value.trim();
        if (!url) {
            renderEditImage('', '');
            return;
        }
        if (el('editImageInput')) el('editImageInput').value = '';
        renderEditImage(url, 'URL');
    });

    const dropZone = el('editDropZone');
    ['dragenter', 'dragover'].forEach(evt => {
        dropZone?.addEventListener(evt, e => {
            e.preventDefault();
            dropZone.classList.add('border-slate-900', 'dark:border-white');
        });
    });
    ['dragleave', 'drop'].forEach(evt => {
        dropZone?.addEventListener(evt, e => {
            e.preventDefault();
            dropZone.classList.remove('border-slate-900', 'dark:border-white');
        });
    });
    dropZone?.addEventListener('drop', e => {
        const file = e.dataTransfer?.files?.[0];
        if (file) applyFileToEditInput(file, 'DROP');
    });

    document.addEventListener('paste', function (e) {
        const modalVisible = el('editModal') && !el('editModal').classList.contains('hidden');
        if (!modalVisible) return;

        const items = e.clipboardData?.items || [];
        for (const item of items) {
            if (item.kind === 'file' && item.type.startsWith('image/')) {
                const rawFile = item.getAsFile();
                if (rawFile) {
                    const ext = (item.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                    const namedFile = new File([rawFile], `pasted-item-${Date.now()}.${ext}`, { type: item.type });
                    applyFileToEditInput(namedFile, 'PASTED');
                    e.preventDefault();
                    return;
                }
            }
        }

        const text = e.clipboardData?.getData('text')?.trim() || '';
        if (/^https?:\/\/\S+/i.test(text) && document.activeElement !== el('editImageUrl') && el('editImageUrl')) {
            el('editImageUrl').value = text;
            if (el('editImageInput')) el('editImageInput').value = '';
            renderEditImage(text, 'PASTED URL');
            e.preventDefault();
        }
    });

    el('editInitial')?.addEventListener('input', e => el('editStock').value = Number(e.target.value) + editIn - Number(el('editUsed').value));
    el('editStock')?.addEventListener('input', e => el('editInitial').value = Math.max(0, Number(e.target.value) + Number(el('editUsed').value) - editIn));

    el('stock-table')?.addEventListener('click', async e => {
        const link = e.target.closest('a[href]');
        if (!link || !new URL(link.href).searchParams.has('page')) return;
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();

        const table = el('stock-table');
        if (table.getAttribute('aria-busy') === 'true') return;
        table.setAttribute('aria-busy', 'true');
        table.style.opacity = '0.5';

        const url = new URL(link.href);
        url.protocol = location.protocol;

        try {
            const response = await fetch(url, { headers: { 'Accept': 'text/html' } });
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.getElementById('stock-table');
            if (!response.ok || !fresh) throw new Error('Table not found');

            table.innerHTML = fresh.innerHTML;
            history.pushState({ stockPage: true }, '', url);
            window.lucide?.createIcons();
        } catch (error) {
            location.href = url;
        } finally {
            table.removeAttribute('aria-busy');
            table.style.opacity = '';
        }
    });

    window.addEventListener('popstate', () => location.reload());

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            toggleModal('inModal', false);
            toggleModal('editModal', false);
            toggleModal('exportModal', false);
        }
    });
</script>
@endpush
@endsection
