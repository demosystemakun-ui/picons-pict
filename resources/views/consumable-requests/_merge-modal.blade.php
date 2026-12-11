{{-- resources/views/consumable-requests/_merge-modal.blade.php --}}
<div id="mergeModal" class="fixed inset-0 z-[100] hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeMergeModal()"></div>

    <div class="fixed inset-0 z-10 flex items-center justify-center p-4 pointer-events-none">
        <div class="pointer-events-auto relative w-full max-w-lg bg-white dark:bg-gray-800 rounded-2xl shadow-2xl overflow-hidden flex flex-col">

            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Merge into Procurement Request (PR)</h3>
                <button type="button" onclick="closeMergeModal()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="p-6 space-y-4">
                {{-- INFO: PR akan dibuat sebagai DRAFT --}}
                <div class="flex items-start gap-3 rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-900/20 px-4 py-3">
                    <svg class="h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div class="text-xs leading-relaxed">
                        <p class="font-semibold text-amber-800 dark:text-amber-300">PR akan dibuat sebagai DRAFT</p>
                        <p class="text-amber-700 dark:text-amber-400 mt-0.5">
                            Nomor PR otomatis dibuat dengan format <span class="font-mono font-semibold">DRAFT-PR1-YYYYMMDD-XXXX</span>.
                            Nomor resmi akan diisi oleh Admin saat proses review.
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Background</label>
                    <textarea id="mergeBackground" rows="2"
                              placeholder="Alasan pengadaan ini diperlukan..."
                              class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Purpose</label>
                    <textarea id="mergePurpose" rows="2"
                              placeholder="Tujuan & dampak jika pengadaan ini dilakukan..."
                              class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500"></textarea>
                </div>
            </div>

            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-2 bg-gray-50 dark:bg-gray-800/50">
                <button type="button" onclick="closeMergeModal()" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600">Cancel</button>
                <button type="button" onclick="processMerge()" class="px-4 py-2 text-sm font-medium text-white bg-slate-900 rounded-lg hover:bg-slate-800 dark:bg-white dark:text-slate-900">Confirm & Merge as Draft</button>
            </div>
        </div>
    </div>
</div>

<script>
    function openMergeModal() {
        const bgInput = document.getElementById('mergeBackground');
        if (bgInput) bgInput.value = '';

        const purposeInput = document.getElementById('mergePurpose');
        if (purposeInput) purposeInput.value = '';

        document.getElementById('mergeModal').classList.remove('hidden');
        if (bgInput) setTimeout(() => bgInput.focus(), 50);
    }

    function closeMergeModal() {
        document.getElementById('mergeModal').classList.add('hidden');
    }

    window.addEventListener('pr-open', function () {
        openMergeModal();
    });

    function processMerge() {
        const background = document.getElementById('mergeBackground')?.value || '';
        const purpose    = document.getElementById('mergePurpose')?.value || '';
        const required_spec = document.getElementById('mergeSpec')?.value || '';

        closeMergeModal();

        // Tidak kirim `no` — backend akan generate DRAFT-PR1-YYYYMMDD-XXXX.
        window.dispatchEvent(new CustomEvent('pr-confirm', {
            detail: {
                is_draft: true,
                background: background,
                purpose: purpose,
                required_spec: required_spec
            }
        }));
    }
</script>