{{-- Save to: resources/views/procurement/comparison/manual-vendor-form.blade.php --}}
@if($procurement->purchase_channel === 'offline' && \App\Http\Middleware\ComparisonAccess::canEdit(auth()->user(), $procurement))
@php
    $rows = $procurement->items->map(fn ($i) => ['name' => $i->item_name, 'qty' => (float) $i->quantity, 'price' => 0])->values();
    $input = 'w-full rounded-lg border border-gray-300 bg-white text-gray-900 text-sm px-3 py-2';
@endphp
<div class="bg-white border border-gray-200 rounded-2xl p-6 mb-6"
     x-data="{ rows: @js($rows->isNotEmpty() ? $rows : [['name' => '', 'qty' => 1, 'price' => 0]]), shipping: 0, discount: 0, tax: 0,
               get total() { return this.rows.reduce((s, r) => s + r.qty * r.price, 0) + +this.shipping - +this.discount + +this.tax } }">
    <h2 class="text-base font-semibold text-gray-900">Add Vendor (Offline Store / Company)</h2>
    <p class="text-sm text-gray-500 mb-4">Save one vendor at a time. Saving the same vendor name again updates it.</p>

    <form method="POST" action="{{ route('procurement.comparisons.store', $procurement) }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <label class="text-sm">Vendor / Store Name *<input name="vendors[0][vendor_name]" required class="{{ $input }}"></label>
            <label class="text-sm">Company Name<input name="vendors[0][company_name]" class="{{ $input }}"></label>
            <label class="text-sm">Payment Method<input name="vendors[0][payment_method]" class="{{ $input }}"></label>
            <label class="text-sm">Estimated Delivery<input name="vendors[0][estimated_delivery]" placeholder="e.g. 3 days" class="{{ $input }}"></label>
        </div>

        <div class="space-y-2">
            <div class="grid grid-cols-12 gap-2 text-xs font-semibold text-gray-500">
                <span class="col-span-6">Item</span><span class="col-span-2">Qty</span><span class="col-span-3">Unit Price (Rp)</span>
            </div>
            <template x-for="(row, i) in rows" :key="i">
                <div class="grid grid-cols-12 gap-2">
                    <input :name="`vendors[0][items][${i}][product_name]`" x-model="row.name" required class="col-span-6 {{ $input }}">
                    <input type="number" min="0.01" step="any" :name="`vendors[0][items][${i}][quantity]`" x-model.number="row.qty" required class="col-span-2 {{ $input }}">
                    <input type="number" min="0" step="any" :name="`vendors[0][items][${i}][unit_price]`" x-model.number="row.price" required class="col-span-3 {{ $input }}">
                    <button type="button" x-show="rows.length > 1" @click="rows.splice(i, 1)" class="col-span-1 text-rose-600" aria-label="Remove item">&times;</button>
                </div>
            </template>
            <button type="button" @click="rows.push({ name: '', qty: 1, price: 0 })" class="text-sm text-teal-600">+ Add Item</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <label class="text-sm">Shipping<input type="number" min="0" name="vendors[0][shipping_cost]" x-model="shipping" class="{{ $input }}"></label>
            <label class="text-sm">Discount<input type="number" min="0" name="vendors[0][discount_voucher]" x-model="discount" class="{{ $input }}"></label>
            <label class="text-sm">Tax (PPN)<input type="number" min="0" name="vendors[0][tax_ppn]" x-model="tax" class="{{ $input }}"></label>
        </div>

        <label class="block text-sm">Notes<textarea name="vendors[0][notes]" rows="2" class="{{ $input }}"></textarea></label>
        <label class="block text-sm">Invoice / Quotation Photos (optional)
            <input type="file" name="invoice_screenshots[]" multiple accept="image/png,image/jpeg,image/webp" class="{{ $input }}">
        </label>

        <div class="flex items-center justify-between">
            <p class="text-sm font-semibold">Total: Rp <span x-text="total.toLocaleString('id-ID')"></span></p>
            <button type="submit" class="rounded-lg bg-teal-600 text-white text-sm font-semibold px-5 py-2.5">Save Vendor</button>
        </div>
    </form>

    @if($procurement->winnerVendor)
        <a href="{{ route('procurement.comparisons.final-pr.create', $procurement) }}"
           class="mt-4 block text-center rounded-lg border border-teal-600 text-teal-700 text-sm font-semibold py-2.5">Continue to PR 2</a>
    @endif
</div>
@endif