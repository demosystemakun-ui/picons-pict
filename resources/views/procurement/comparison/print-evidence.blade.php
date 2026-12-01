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
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 1px solid #e5e7eb;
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
            padding: 2px 6px;
            border-radius: 9999px;
            background: #059669;
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 700;
            line-height: 1.1;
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
            .toolbar { display: none; }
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

            $path = ltrim((string) ($att->file_path ?? ''), '/');
            $disk = (string) ($att->disk ?? '');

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

            if (!empty($att->url) && preg_match('#^https?://#i', (string) $att->url)) {
                return (string) $att->url;
            }

            if ($path !== '' && $disk !== '' && config("filesystems.disks.{$disk}")) {
                try {
                    return \Illuminate\Support\Facades\Storage::disk($disk)->url($path);
                } catch (\Throwable $e) {
                    // lanjut ke fallback
                }
            }

            return !empty($att->url) ? (string) $att->url : ($path !== '' ? asset('storage/' . $path) : '');
        };

        // Ambil kandidat SAW dari notes vendor pemenang
        $vendorsForSaw = ($procurement->vendors ?? collect());
        $winnerVendor = $procurement->winnerVendor ?? $vendorsForSaw->firstWhere('is_winner', true);

        $recommendedEntries = collect();
        $rejectedEntries = collect();

        foreach ($vendorsForSaw as $v) {
            if ($winnerVendor && (int) $v->id !== (int) $winnerVendor->id) {
                continue;
            }

            if (!empty($v->notes) && preg_match('/<!--SAW_CANDIDATES:(.*?)-->/s', (string) $v->notes, $m)) {
                $decoded = json_decode($m[1], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $entry) {
                        $itemRow = [
                            'product_name'   => strtolower((string) ($entry['product_name'] ?? '')),
                            'category_label' => strtolower((string) ($entry['category_label'] ?? '')),
                            'saw_score'      => (float) ($entry['saw_score'] ?? 0),
                        ];
                        if (!empty($entry['is_recommended'])) {
                            $recommendedEntries->push($itemRow);
                        } else {
                            $rejectedEntries->push($itemRow);
                        }
                    }
                }
            }
        }

        // Nama produk yang masuk di item vendor pemenang (sudah lolos seleksi SAW)
        $winnerItemNames = collect();
        if ($winnerVendor && method_exists($winnerVendor, 'items')) {
            $winnerItemNames = ($winnerVendor->items ?? collect())
                ->pluck('product_name')
                ->filter()
                ->map(fn ($n) => strtolower((string) $n))
                ->values();
        }

        $extractKeywords = function (string $text): array {
            $tokens = preg_split('/[^a-z0-9]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $stop = ['meja', 'laptop', 'monitor', 'keyboard', 'pr', 'final', 'vendor', 'shopee', 'nota', 'bukti', 'pasted', 'png', 'jpg', 'jpeg', 'webp'];
            return array_values(array_unique(array_filter($tokens, fn ($t) => strlen($t) >= 3 && !in_array($t, $stop, true))));
        };

        $isSawSelectedAttachment = function ($att) use (
            $recommendedEntries,
            $rejectedEntries,
            $winnerVendor,
            $winnerItemNames,
            $extractKeywords
        ): ?string {
            if (!$att || !$winnerVendor) {
                return null;
            }

            if ((int) ($att->procurement_vendor_id ?? 0) !== (int) $winnerVendor->id) {
                return null;
            }

            $fileLabel = strtolower(trim((string) ($att->original_name ?? basename((string) ($att->file_path ?? '')))));

            // Jika ada log kandidat SAW (recommended & rejected), cek apakah label/nama cocok dengan item yang ditolak
            if ($recommendedEntries->isNotEmpty() || $rejectedEntries->isNotEmpty()) {
                foreach ($rejectedEntries as $rej) {
                    foreach ($extractKeywords($rej['product_name']) as $kw) {
                        if ($fileLabel !== '' && str_contains($fileLabel, $kw)) {
                            return null;
                        }
                    }
                }

                foreach ($recommendedEntries as $rec) {
                    foreach ($extractKeywords($rec['product_name']) as $kw) {
                        if ($fileLabel !== '' && str_contains($fileLabel, $kw)) {
                            return 'Terpilih SAW (' . number_format($rec['saw_score'], 4) . ')';
                        }
                    }
                }
            }

            // Jika nama file tidak mengandung nama spesifik produk (misal pasted_...png),
            // tandai hanya bila cocok dengan nama spesifik produk pemenang (bukan kata umum seperti "meja")
            foreach ($winnerItemNames as $itemName) {
                foreach ($extractKeywords($itemName) as $kw) {
                    if ($fileLabel !== '' && str_contains($fileLabel, $kw)) {
                        return 'Terpilih SAW';
                    }
                }
            }

            return null;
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
            <strong>Dokumen Lampiran:</strong> Bukti Screenshot Harga Vendor
        </div>
        <button type="button" onclick="window.print()" class="btn-print">
            Cetak Lampiran Bukti Gambar
        </button>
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
                            $sawBadgeText = $cell ? $isSawSelectedAttachment($cell['item']) : null;
                        @endphp
                        @if($cell)
                            <div class="evidence-box {{ $sawBadgeText ? 'is-saw-selected' : '' }}">
                                <div class="evidence-caption">
                                    <span class="caption-left">
                                        <span>{{ $cell['label'] }}</span>
                                        @if($sawBadgeText)
                                            <span class="saw-check-badge">&#10003; {{ $sawBadgeText }}</span>
                                        @endif
                                    </span>
                                    <span>{{ \Illuminate\Support\Str::limit($cell['item']->original_name ?? basename($cell['item']->file_path ?? ''), 32) }}</span>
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
</body>
</html>