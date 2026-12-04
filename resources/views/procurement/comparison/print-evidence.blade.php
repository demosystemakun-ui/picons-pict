<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Lampiran Bukti Gambar Harga - {{ $procurement->no }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 14px;
            color: #111827;
            background: #ffffff;
        }
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 1px solid #e5e7eb;
            flex-wrap: wrap;
        }
        .toolbar-actions {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-secondary {
            padding: 6px 10px;
            background: #f3f4f6;
            color: #111827;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-secondary:hover {
            background: #e5e7eb;
        }
        .btn-print {
            padding: 6px 14px;
            background: #0d9488;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-print:hover {
            background: #0f766e;
        }
        .doc-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            border-bottom: 1.5px solid #111827;
            padding-bottom: 6px;
            margin-bottom: 14px;
        }
        .doc-title {
            margin: 0 0 3px;
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .doc-meta {
            font-size: 10.5px;
            color: #374151;
            line-height: 1.35;
        }
        .pair-rows {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .pair-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            align-items: stretch;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .evidence-box {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 8px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .evidence-box.is-saw-selected {
            border: 1.5px solid #059669;
            background: #f0fdf4;
        }
        .evidence-caption {
            font-size: 10px;
            font-weight: 600;
            color: #4b5563;
            margin-bottom: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .caption-left {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .saw-check-badge {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 2px 7px;
            border-radius: 9999px;
            background: #059669;
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 700;
            line-height: 1.1;
        }
        .saw-toggle-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 7px;
            border-radius: 9999px;
            border: 1px solid #d1d5db;
            background: #ffffff;
            color: #374151;
            font-size: 9.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .saw-toggle-btn:hover {
            border-color: #059669;
            color: #059669;
        }
        .evidence-box.is-saw-selected .saw-toggle-btn {
            border-color: #059669;
            background: #dcfce7;
            color: #065f46;
        }
        .shot-cell {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 205px;
            overflow: hidden;
        }
        .shot-cell img {
            max-width: 100%;
            max-height: 200px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .empty-state {
            padding: 24px;
            text-align: center;
            border: 1px dashed #d1d5db;
            border-radius: 8px;
            font-size: 12px;
            color: #6b7280;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm 10mm;
            }
            .toolbar,
            .saw-toggle-btn { display: none !important; }
            body { margin: 0; }
            .doc-header { margin-bottom: 10px; padding-bottom: 5px; }
            .pair-rows { gap: 12px; }
            .pair-row { gap: 14px; }
            .evidence-box { padding: 6px; }
            .evidence-box.is-saw-selected {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .saw-check-badge {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .shot-cell { height: 190px; }
            .shot-cell img { max-height: 185px; }
        }
    </style>
</head>
<body>
    @php
        $attachments = ($procurement->attachments ?? collect())->values();

        $resolveEvidenceUrl = function ($att): string {
            if (!$att) {
                return '';
            }

            $path = ltrim((string) data_get($att, 'file_path', ''), '/');
            $disk = (string) data_get($att, 'disk', '');

            if ($disk === '' && config('filesystems.disks.r2')) {
                $disk = 'r2';
            }

            if ($disk === 'r2' && $path !== '' && config('filesystems.disks.r2')) {
                try {
                    $r2Url = rtrim((string) config('filesystems.disks.r2.url', ''), '/');
                    if ($r2Url !== '') {
                        return $r2Url . '/' . $path;
                    }
                    return \Illuminate\Support\Facades\Storage::disk('r2')->temporaryUrl($path, now()->addMinutes(60));
                } catch (\Throwable $e) {
                    // lanjut ke fallback
                }
            }

            $rawUrl = (string) data_get($att, 'url', '');
            if ($rawUrl !== '' && preg_match('#^https?://#i', $rawUrl)) {
                return $rawUrl;
            }

            if ($path !== '' && $disk !== '' && config("filesystems.disks.{$disk}")) {
                try {
                    return \Illuminate\Support\Facades\Storage::disk($disk)->url($path);
                } catch (\Throwable $e) {
                    // lanjut ke fallback
                }
            }

            return $rawUrl !== '' ? $rawUrl : ($path !== '' ? asset('storage/' . $path) : '');
        };

        // Kumpulkan kata kunci produk/vendor yang terpilih SAW
        $sawSelectedKeywords = collect(data_get($procurement, 'saw_selected_keywords', []));

        $sawCandidates = collect(
            data_get($procurement, 'saw_recommended_items')
            ?? data_get($procurement, 'saw_winners')
            ?? data_get($procurement, 'recommended_items')
            ?? data_get($procurement, 'winner_items')
            ?? data_get($procurement, 'winner.items')
            ?? data_get($procurement, 'winnerVendor.items')
            ?? []
        );

        foreach ($sawCandidates as $cand) {
            $title = strtolower(trim((string) (
                data_get($cand, 'product_name')
                ?? data_get($cand, 'item_name')
                ?? data_get($cand, 'name')
                ?? ''
            )));
            if ($title !== '') {
                $sawSelectedKeywords->push($title);
                foreach (preg_split('/[\s\/\-|(),]+/', $title) as $token) {
                    $token = trim($token);
                    if (mb_strlen($token) >= 4 && !in_array($token, ['meja', 'kerja', 'kantor', 'belajar', 'minimalis', 'printer', 'harga', 'satuan', 'terjual', 'rating'], true)) {
                        $sawSelectedKeywords->push($token);
                    }
                }
            }
        }

        foreach ([
            data_get($procurement, 'winner.company_name'),
            data_get($procurement, 'winner.vendor_name'),
            data_get($procurement, 'winnerVendor.vendor_name'),
        ] as $vName) {
            $cleanVendor = strtolower(trim((string) $vName));
            if ($cleanVendor !== '' && $cleanVendor !== 'shopee') {
                $sawSelectedKeywords->push($cleanVendor);
            }
        }

        $sawSelectedKeywords = $sawSelectedKeywords
            ->map(fn ($k) => strtolower(trim((string) $k)))
            ->filter(fn ($k) => mb_strlen($k) >= 3)
            ->unique()
            ->values();

        $parseSawAutoFlag = function ($att) use ($sawSelectedKeywords): bool {
            if (!$att) {
                return false;
            }

            foreach (['is_saw_selected', 'is_saw_winner', 'is_recommended', 'saw_selected', 'is_winner'] as $flagKey) {
                $val = data_get($att, $flagKey);
                if ($val === true || $val === 1 || $val === '1') {
                    return true;
                }
            }

            $rawName = (string) data_get($att, 'original_name', '');
            if (str_contains($rawName, '[SAW:OK]')) {
                return true;
            }
            if (str_contains($rawName, '[SAW:NO]')) {
                return false;
            }

            $haystack = strtolower(trim(
                $rawName . ' ' .
                (string) data_get($att, 'file_path', '') . ' ' .
                (string) data_get($att, 'caption', '') . ' ' .
                (string) data_get($att, 'notes', '') . ' ' .
                (string) data_get($att, 'vendor.company_name', '') . ' ' .
                (string) data_get($att, 'vendor.vendor_name', '')
            ));

            foreach ($sawSelectedKeywords as $kw) {
                if ($kw !== '' && str_contains($haystack, $kw)) {
                    return true;
                }
            }

            return false;
        };

        $cleanAttachmentName = function ($att): string {
            $rawName = (string) (data_get($att, 'original_name') ?: basename((string) data_get($att, 'file_path', '')));
            return trim(str_replace([' [SAW:OK]', ' [SAW:NO]', '[SAW:OK]', '[SAW:NO]'], '', $rawName));
        };

        $sorted = $attachments->sortBy(function ($a) {
            return [$a->created_at?->getTimestamp() ?? 0, $a->sort_order ?? 0, $a->id ?? 0];
        })->values();

        $products = $sorted->filter(fn ($a) => ($a->attachment_type ?? null) === 'product')->values();
        $invoices = $sorted->filter(fn ($a) => ($a->attachment_type ?? null) === 'invoice')->values();
        $untyped  = $sorted->filter(fn ($a) => !in_array($a->attachment_type ?? null, ['product', 'invoice'], true))->values();

        $rows = collect();

        if ($products->isNotEmpty() && $invoices->isNotEmpty()) {
            $maxPair = max($products->count(), $invoices->count());
            for ($i = 0; $i < $maxPair; $i++) {
                $rows->push([
                    'left'  => $products->get($i) ? ['item' => $products->get($i), 'label' => 'Produk #' . ($i + 1)] : null,
                    'right' => $invoices->get($i) ? ['item' => $invoices->get($i), 'label' => 'Nota #' . ($i + 1)] : null,
                ]);
            }
        } else {
            $seq = $sorted;
            for ($i = 0; $i < $seq->count(); $i += 2) {
                $leftItem  = $seq->get($i);
                $rightItem = $seq->get($i + 1);

                $rows->push([
                    'left'  => $leftItem ? [
                        'item'  => $leftItem,
                        'label' => (($leftItem->attachment_type ?? '') === 'product' ? 'Produk' : (($leftItem->attachment_type ?? '') === 'invoice' ? 'Nota' : 'Bukti')) . ' #' . ($i + 1),
                    ] : null,
                    'right' => $rightItem ? [
                        'item'  => $rightItem,
                        'label' => (($rightItem->attachment_type ?? '') === 'product' ? 'Produk' : (($rightItem->attachment_type ?? '') === 'invoice' ? 'Nota' : 'Bukti')) . ' #' . ($i + 2),
                    ] : null,
                ]);
            }
        }

        if ($products->isNotEmpty() && $invoices->isNotEmpty() && $untyped->isNotEmpty()) {
            for ($i = 0; $i < $untyped->count(); $i += 2) {
                $leftItem  = $untyped->get($i);
                $rightItem = $untyped->get($i + 1);
                $rows->push([
                    'left'  => $leftItem ? ['item' => $leftItem, 'label' => 'Bukti #' . ($i + 1)] : null,
                    'right' => $rightItem ? ['item' => $rightItem, 'label' => 'Bukti #' . ($i + 2)] : null,
                ]);
            }
        }
    @endphp

    <div class="toolbar">
        <div class="doc-meta">
            <strong>Dokumen Lampiran:</strong> Bukti Screenshot Harga Vendor (Tanda centang otomatis dari hasil seleksi SAW)
        </div>
        <div class="toolbar-actions">
            <button type="button" onclick="clearSawMarks()" class="btn-secondary">Reset Centang Manual</button>
            <button type="button" onclick="window.print()" class="btn-print">
                Cetak Lampiran Bukti Gambar
            </button>
        </div>
    </div>

    <div class="doc-header">
        <div>
            <h1 class="doc-title">LAMPIRAN BUKTI SCREENSHOT HARGA VENDOR</h1>
            <div class="doc-meta">
                <div><strong>PR Awal:</strong> {{ $procurement->no }} — {{ $procurement->description }}</div>
                @if($procurement->finalComparison?->final_number)
                    <div><strong>PR Final:</strong> {{ $procurement->finalComparison->final_number }}</div>
                @endif
                @if($procurement->winnerVendor)
                    <div>
                        <strong>Vendor Terpilih:</strong> {{ $procurement->winnerVendor->vendor_name }}
                        (Rp {{ number_format((float) $procurement->winnerVendor->total_price, 0, ',', '.') }})
                    </div>
                @endif
            </div>
        </div>
        <div class="doc-meta" style="text-align: right;">
            <div><strong>Jumlah Lampiran:</strong> {{ $attachments->count() }} gambar</div>
            <div><strong>Tanggal Cetak:</strong> {{ now()->format('d/m/Y H:i') }}</div>
        </div>
    </div>

    @if($rows->isNotEmpty())
        <div class="pair-rows">
            @foreach($rows as $row)
                <div class="pair-row">
                    @foreach(['left', 'right'] as $side)
                        @php
                            $cell = $row[$side] ?? null;
                            $attId = $cell ? ($cell['item']->id ?? md5(($cell['item']->file_path ?? '') . $cell['label'])) : null;
                            $autoSaw = $cell ? $parseSawAutoFlag($cell['item']) : false;
                        @endphp
                        @if($cell)
                            <div class="evidence-box {{ $autoSaw ? 'is-saw-selected' : '' }}"
                                 data-att-key="{{ $attId }}"
                                 data-auto-saw="{{ $autoSaw ? '1' : '0' }}">
                                <div class="evidence-caption">
                                    <span class="caption-left">
                                        <span>{{ $cell['label'] }}</span>
                                        <span class="saw-check-badge" data-saw-badge style="{{ $autoSaw ? 'display: inline-flex;' : 'display: none;' }}">&#10003; Terpilih SAW</span>
                                        <button type="button" class="saw-toggle-btn" onclick="toggleSawMark('{{ $attId }}')">
                                            &#10003; Centang SAW
                                        </button>
                                    </span>
                                    <span>{{ \Illuminate\Support\Str::limit($cleanAttachmentName($cell['item']), 32) }}</span>
                                </div>
                                <div class="shot-cell">
                                    <img src="{{ $resolveEvidenceUrl($cell['item']) }}" alt="{{ $cell['label'] }}">
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        <div class="empty-state">
            Belum ada lampiran gambar bukti harga yang tersimpan untuk pengajuan ini.
        </div>
    @endif

    <script>
        (function () {
            const storageKey = 'saw_manual_override_evidence_{{ $procurement->id ?? 'default' }}';

            function loadOverride() {
                try {
                    const raw = localStorage.getItem(storageKey);
                    const parsed = raw ? JSON.parse(raw) : {};
                    return (parsed && typeof parsed === 'object') ? parsed : {};
                } catch (e) {
                    return {};
                }
            }

            function saveOverride(obj) {
                try {
                    localStorage.setItem(storageKey, JSON.stringify(obj));
                } catch (e) {}
            }

            function isSelected(box, overrides) {
                const key = box.getAttribute('data-att-key');
                const autoVal = box.getAttribute('data-auto-saw') === '1';
                if (Object.prototype.hasOwnProperty.call(overrides, key)) {
                    return Boolean(overrides[key]);
                }
                return autoVal;
            }

            function renderMarks() {
                const overrides = loadOverride();
                document.querySelectorAll('.evidence-box[data-att-key]').forEach((box) => {
                    const checked = isSelected(box, overrides);
                    box.classList.toggle('is-saw-selected', checked);

                    const badge = box.querySelector('[data-saw-badge]');
                    if (badge) {
                        badge.style.display = checked ? 'inline-flex' : 'none';
                    }

                    const btn = box.querySelector('.saw-toggle-btn');
                    if (btn) {
                        btn.innerHTML = checked ? '&#10003; Terpilih SAW (Ubah)' : '&#10003; Centang SAW';
                    }
                });
            }

            window.toggleSawMark = function (key) {
                const box = document.querySelector('.evidence-box[data-att-key="' + key + '"]');
                if (!box) return;
                const overrides = loadOverride();
                const current = isSelected(box, overrides);
                overrides[key] = !current;
                saveOverride(overrides);
                renderMarks();
            };

            window.clearSawMarks = function () {
                saveOverride({});
                renderMarks();
            };

            document.addEventListener('DOMContentLoaded', renderMarks);
            renderMarks();
        })();
    </script>
</body>
</html>