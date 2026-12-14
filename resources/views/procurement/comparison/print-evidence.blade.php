<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Price Evidence Images - {{ $procurement->no }}</title>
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
            flex-wrap: wrap;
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
        .btn-secondary:hover { background: #e5e7eb; }
        .btn-secondary.active {
            background: #ecfdf5;
            border-color: #059669;
            color: #065f46;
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
        .btn-print:hover { background: #0f766e; }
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
        .pair-row.is-hidden-row { display: none; }
        .evidence-box {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 8px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .evidence-box.is-winner-evidence {
            border: 1.5px solid #059669;
            background: #f0fdf4;
        }
        .evidence-box.is-hidden-by-filter { display: none; }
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
        .winner-badge {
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
        .other-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 6px;
            border-radius: 9999px;
            background: #f3f4f6;
            color: #4b5563;
            font-size: 9px;
            font-weight: 600;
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
            @page { size: A4 portrait; margin: 8mm 10mm; }
            .toolbar { display: none !important; }
            body { margin: 0; }
            .doc-header { margin-bottom: 10px; padding-bottom: 5px; }
            .pair-rows { gap: 12px; }
            .pair-row { gap: 14px; }
            .pair-row.is-hidden-row { display: none !important; }
            .evidence-box { padding: 6px; }
            .evidence-box.is-hidden-by-filter { display: none !important; }
            .evidence-box.is-winner-evidence,
            .winner-badge {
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
        $allAttachments = ($procurement->attachments ?? collect())->values();
        $winner = $procurement->winnerVendor;

        $winnerKeywords = collect([
            strtolower((string) ($winner?->marketplace ?? '')),
            strtolower((string) ($winner?->vendor_name ?? '')),
        ])->flatMap(function ($str) {
            $str = preg_replace('/\b(official|store|mall|id|indonesia)\b/i', ' ', $str);
            return array_filter(preg_split('/[\s\-\/_,]+/', trim((string) $str)));
        })->filter(fn ($k) => strlen($k) >= 3)->unique()->values();

        $matchesWinner = function ($att) use ($winner, $winnerKeywords): bool {
            if (!$winner) {
                return true;
            }

            $attVendorId = data_get($att, 'vendor_id') ?? data_get($att, 'procurement_vendor_id');
            if ($attVendorId !== null && (string) $attVendorId !== '') {
                return (string) $attVendorId === (string) $winner->id;
            }

            $haystack = strtolower(implode(' ', [
                (string) data_get($att, 'original_name', ''),
                (string) data_get($att, 'file_path', ''),
                (string) data_get($att, 'notes', ''),
            ]));

            foreach ($winnerKeywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    return true;
                }
            }

            return false;
        };

        $winnerAttachments = $winner
            ? $allAttachments->filter(fn ($a) => $matchesWinner($a))->values()
            : $allAttachments;

        $hasStrictWinnerMatches = $winner && $winnerAttachments->isNotEmpty();

        $resolveEvidenceUrl = function ($att): string {
            if (!$att) return '';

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
                }
            }

            return $rawUrl !== '' ? $rawUrl : ($path !== '' ? asset('storage/' . $path) : '');
        };

        $cleanAttachmentName = function ($att): string {
            $rawName = (string) (data_get($att, 'original_name') ?: basename((string) data_get($att, 'file_path', '')));
            return trim(str_replace([' [SAW:OK]', ' [SAW:NO]', '[SAW:OK]', '[SAW:NO]'], '', $rawName));
        };

        $sorted = $allAttachments->sortBy(function ($a) {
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
                    'left'  => $products->get($i) ? ['item' => $products->get($i), 'label' => 'Product #' . ($i + 1)] : null,
                    'right' => $invoices->get($i) ? ['item' => $invoices->get($i), 'label' => 'Invoice #' . ($i + 1)] : null,
                ]);
            }
        } else {
            for ($i = 0; $i < $sorted->count(); $i += 2) {
                $leftItem  = $sorted->get($i);
                $rightItem = $sorted->get($i + 1);

                $rows->push([
                    'left'  => $leftItem ? [
                        'item'  => $leftItem,
                        'label' => (($leftItem->attachment_type ?? '') === 'product' ? 'Product' : (($leftItem->attachment_type ?? '') === 'invoice' ? 'Invoice' : 'Evidence')) . ' #' . ($i + 1),
                    ] : null,
                    'right' => $rightItem ? [
                        'item'  => $rightItem,
                        'label' => (($rightItem->attachment_type ?? '') === 'product' ? 'Product' : (($rightItem->attachment_type ?? '') === 'invoice' ? 'Invoice' : 'Evidence')) . ' #' . ($i + 2),
                    ] : null,
                ]);
            }
        }

        if ($products->isNotEmpty() && $invoices->isNotEmpty() && $untyped->isNotEmpty()) {
            for ($i = 0; $i < $untyped->count(); $i += 2) {
                $leftItem  = $untyped->get($i);
                $rightItem = $untyped->get($i + 1);
                $rows->push([
                    'left'  => $leftItem ? ['item' => $leftItem, 'label' => 'Evidence #' . ($i + 1)] : null,
                    'right' => $rightItem ? ['item' => $rightItem, 'label' => 'Evidence #' . ($i + 2)] : null,
                ]);
            }
        }

        $initialVisibleCount = $hasStrictWinnerMatches ? $winnerAttachments->count() : $allAttachments->count();
    @endphp

    <div class="toolbar">
        <div class="doc-meta">
            <strong>Attachment Document:</strong>
            @if($winner)
                Bukti Nota &amp; Barang Pemenang (<strong>{{ $winner->vendor_name }}</strong>)
                @if(!$hasStrictWinnerMatches && $allAttachments->isNotEmpty())
                    <span style="color:#b45309;">— lampiran belum terikat ke vendor pemenang, menampilkan semua file</span>
                @endif
            @else
                Semua Bukti Screenshot Vendor
            @endif
        </div>
        <div class="toolbar-actions">
            @if($hasStrictWinnerMatches)
                <button type="button" id="btnWinnerOnly" onclick="setWinnerOnly(true)" class="btn-secondary active">
                    Winner Only ({{ $winnerAttachments->count() }})
                </button>
                <button type="button" id="btnShowAll" onclick="setWinnerOnly(false)" class="btn-secondary">
                    Show All Vendors ({{ $allAttachments->count() }})
                </button>
            @endif
            <button type="button" onclick="window.print()" class="btn-print">
                Print Evidence Images
            </button>
        </div>
    </div>

    <div class="doc-header">
        <div>
            <h1 class="doc-title">VENDOR PRICE SCREENSHOT EVIDENCE</h1>
            <div class="doc-meta">
                <div><strong>Initial PR:</strong> {{ $procurement->no }} — {{ $procurement->description }}</div>
                @if($procurement->finalComparison?->final_number)
                    <div><strong>Final PR:</strong> {{ $procurement->finalComparison->final_number }}</div>
                @endif
                @if($winner)
                    <div>
                        <strong>Selected Vendor:</strong> {{ $winner->vendor_name }}
                        (Rp {{ number_format((float) $winner->total_price, 0, ',', '.') }})
                    </div>
                @endif
            </div>
        </div>
        <div class="doc-meta" style="text-align: right;">
            <div><strong>Attachments:</strong> <span id="visibleCountLabel">{{ $initialVisibleCount }}</span> images</div>
            <div><strong>Print Date:</strong> {{ now()->format('d/m/Y H:i') }}</div>
        </div>
    </div>

    @if($rows->isNotEmpty())
        <div class="pair-rows">
            @foreach($rows as $row)
                @php
                    $leftIsWinner  = ($row['left'] ?? null) ? $matchesWinner($row['left']['item']) : false;
                    $rightIsWinner = ($row['right'] ?? null) ? $matchesWinner($row['right']['item']) : false;
                @endphp
                <div class="pair-row" data-pair-row>
                    @foreach(['left' => $leftIsWinner, 'right' => $rightIsWinner] as $side => $isWin)
                        @php $cell = $row[$side] ?? null; @endphp
                        @if($cell)
                            @php $attVendorLabel = data_get($cell['item'], 'vendor.vendor_name') ?: data_get($cell['item'], 'vendor.marketplace'); @endphp
                            <div class="evidence-box {{ $isWin ? 'is-winner-evidence' : '' }}"
                                 data-is-winner="{{ $isWin ? '1' : '0' }}">
                                <div class="evidence-caption">
                                    <span class="caption-left">
                                        <span>{{ $cell['label'] }}</span>
                                        @if($isWin && $winner)
                                            <span class="winner-badge">&#10003; {{ $winner->vendor_name }}</span>
                                        @elseif($attVendorLabel)
                                            <span class="other-badge">{{ $attVendorLabel }}</span>
                                        @endif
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
            No price evidence images have been attached to this request.
        </div>
    @endif

    <script>
        (function () {
            let winnerOnlyMode = {{ $hasStrictWinnerMatches ? 'true' : 'false' }};

            function applyFilter() {
                let visibleCount = 0;

                document.querySelectorAll('[data-pair-row]').forEach((row) => {
                    const boxes = Array.from(row.querySelectorAll('.evidence-box'));
                    let rowVisibleBoxes = 0;

                    boxes.forEach((box) => {
                        const isWinner = box.getAttribute('data-is-winner') === '1';
                        const show = !winnerOnlyMode || isWinner;
                        box.classList.toggle('is-hidden-by-filter', !show);
                        if (show) {
                            rowVisibleBoxes++;
                            visibleCount++;
                        }
                    });

                    row.classList.toggle('is-hidden-row', rowVisibleBoxes === 0);
                });

                const countEl = document.getElementById('visibleCountLabel');
                if (countEl) countEl.textContent = String(visibleCount);

                const btnWinner = document.getElementById('btnWinnerOnly');
                const btnAll = document.getElementById('btnShowAll');
                if (btnWinner) btnWinner.classList.toggle('active', winnerOnlyMode);
                if (btnAll) btnAll.classList.toggle('active', !winnerOnlyMode);
            }

            window.setWinnerOnly = function (onlyWinner) {
                winnerOnlyMode = Boolean(onlyWinner);
                applyFilter();
            };

            document.addEventListener('DOMContentLoaded', applyFilter);
            applyFilter();
        })();
    </script>
</body>
</html>