<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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

        .reorder-hint {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 12px;
            padding: 7px 10px;
            border: 1px dashed #93c5fd;
            background: #eff6ff;
            border-radius: 6px;
            font-size: 11.5px;
            color: #1e3a8a;
        }
        .save-status { font-weight: 700; white-space: nowrap; }
        .save-status.saving { color: #b45309; }
        .save-status.saved  { color: #047857; }
        .save-status.error  { color: #b91c1c; }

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

        /* Grid datar 2 kolom: urutan baca kiri→kanan, atas→bawah = urutan print */
        .evidence-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px 20px;
            align-items: stretch;
        }
        .evidence-box {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 8px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .evidence-box.is-winner-evidence {
            border: 1.5px solid #059669;
            background: #f0fdf4;
        }
        .evidence-box.is-hidden-by-filter { display: none; }
        .evidence-box.drag-ghost { opacity: .35; outline: 2px dashed #2563eb; }
        .evidence-box.sortable-chosen { box-shadow: 0 6px 18px rgba(0,0,0,.18); }

        .evidence-caption {
            font-size: 10px;
            font-weight: 600;
            color: #4b5563;
            margin-bottom: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            cursor: grab;
            user-select: none;
        }
        .evidence-caption:active { cursor: grabbing; }
        .caption-left {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .grip { font-size: 14px; line-height: 1; color: #6b7280; letter-spacing: -2px; }
        .pos-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 22px;
            height: 18px;
            padding: 0 6px;
            border-radius: 9999px;
            background: #1f2937;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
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
            pointer-events: none; /* supaya drag tidak menarik gambar */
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
            .toolbar, .reorder-hint, .grip, .pos-chip { display: none !important; }
            body { margin: 0; }
            .doc-header { margin-bottom: 10px; padding-bottom: 5px; }
            .evidence-grid { gap: 12px 14px; }
            .evidence-box { padding: 6px; }
            .evidence-box.is-hidden-by-filter { display: none !important; }
            .evidence-caption { cursor: default; }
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

        /* ── URUTAN: sort_order (hasil drag & drop) lalu id ── */
        $sorted = $allAttachments->sortBy(function ($a) {
            return sprintf('%08d-%010d', (int) ($a->sort_order ?? 0), (int) ($a->id ?? 0));
        })->values();

        // Urutan dianggap "sudah diatur" kalau sort_order tidak seragam (hasil drag & drop / upload berurutan)
        $manualOrder = $sorted->map(fn ($a) => (int) ($a->sort_order ?? 0))->unique()->count() > 1;

        $products = $sorted->filter(fn ($a) => ($a->attachment_type ?? null) === 'product')->values();
        $invoices = $sorted->filter(fn ($a) => ($a->attachment_type ?? null) === 'invoice')->values();
        $untyped  = $sorted->filter(fn ($a) => !in_array($a->attachment_type ?? null, ['product', 'invoice'], true))->values();

        if (!$manualOrder && $products->isNotEmpty() && $invoices->isNotEmpty()) {
            // Default (belum pernah diatur): Product kiri, Invoice kanan
            $ordered = collect();
            $maxPair = max($products->count(), $invoices->count());
            for ($i = 0; $i < $maxPair; $i++) {
                if ($products->get($i)) $ordered->push($products->get($i));
                if ($invoices->get($i)) $ordered->push($invoices->get($i));
            }
            foreach ($untyped as $u) $ordered->push($u);
        } else {
            $ordered = $sorted;
        }

        $typeCounters = [];
        $cards = $ordered->values()->map(function ($att) use (&$typeCounters) {
            $type  = (string) ($att->attachment_type ?? '');
            $base  = $type === 'product' ? 'Product' : ($type === 'invoice' ? 'Invoice' : 'Evidence');
            $typeCounters[$base] = ($typeCounters[$base] ?? 0) + 1;
            return ['item' => $att, 'label' => $base . ' #' . $typeCounters[$base]];
        });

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

    @if($cards->isNotEmpty())
        <div class="reorder-hint">
            <span>&#8645; Tarik kotak lewat bagian judulnya untuk mengubah urutan. Urutan tersimpan otomatis dan dipakai saat print (di halaman ini maupun di Final PR).</span>
            <span id="saveStatus" class="save-status"></span>
        </div>
    @endif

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

    @if($cards->isNotEmpty())
        <div class="evidence-grid" id="evidenceGrid">
            @foreach($cards as $card)
                @php
                    $isWin = $matchesWinner($card['item']);
                    $attVendorLabel = data_get($card['item'], 'vendor.vendor_name') ?: data_get($card['item'], 'vendor.marketplace');
                @endphp
                <div class="evidence-box {{ $isWin ? 'is-winner-evidence' : '' }}"
                     data-id="{{ $card['item']->id }}"
                     data-is-winner="{{ $isWin ? '1' : '0' }}">
                    <div class="evidence-caption">
                        <span class="caption-left">
                            <span class="grip" title="Tarik untuk pindah urutan">&#8942;&#8942;</span>
                            <span class="pos-chip">-</span>
                            <span>{{ $card['label'] }}</span>
                            @if($isWin && $winner)
                                <span class="winner-badge">&#10003; {{ $winner->vendor_name }}</span>
                            @elseif($attVendorLabel)
                                <span class="other-badge">{{ $attVendorLabel }}</span>
                            @endif
                        </span>
                        <span>{{ \Illuminate\Support\Str::limit($cleanAttachmentName($card['item']), 32) }}</span>
                    </div>
                    <div class="shot-cell">
                        <img src="{{ $resolveEvidenceUrl($card['item']) }}" alt="{{ $card['label'] }}">
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="empty-state">
            No price evidence images have been attached to this request.
        </div>
    @endif

    <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js"></script>
    <script>
        (function () {
            let winnerOnlyMode = {{ $hasStrictWinnerMatches ? 'true' : 'false' }};
            const grid       = document.getElementById('evidenceGrid');
            const statusEl   = document.getElementById('saveStatus');
            const reorderUrl = @json(url('/procurement/' . $procurement->id . '/comparisons/evidence-order'));
            const csrf       = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            let saveTimer    = null;

            function setStatus(text, cls) {
                if (!statusEl) return;
                statusEl.textContent = text;
                statusEl.className = 'save-status ' + (cls || '');
            }

            function renumber() {
                if (!grid) return;
                let n = 0;
                grid.querySelectorAll('.evidence-box').forEach((box) => {
                    if (box.classList.contains('is-hidden-by-filter')) return;
                    n++;
                    const chip = box.querySelector('.pos-chip');
                    if (chip) chip.textContent = String(n);
                });
            }

            function applyFilter() {
                let visibleCount = 0;

                document.querySelectorAll('.evidence-box').forEach((box) => {
                    const isWinner = box.getAttribute('data-is-winner') === '1';
                    const show = !winnerOnlyMode || isWinner;
                    box.classList.toggle('is-hidden-by-filter', !show);
                    if (show) visibleCount++;
                });

                const countEl = document.getElementById('visibleCountLabel');
                if (countEl) countEl.textContent = String(visibleCount);

                const btnWinner = document.getElementById('btnWinnerOnly');
                const btnAll = document.getElementById('btnShowAll');
                if (btnWinner) btnWinner.classList.toggle('active', winnerOnlyMode);
                if (btnAll) btnAll.classList.toggle('active', !winnerOnlyMode);

                renumber();
            }

            function saveOrder() {
                // Kirim urutan SEMUA kotak (termasuk yang disembunyikan filter) supaya posisi tidak hilang
                const ids = Array.from(grid.querySelectorAll('.evidence-box')).map((el) => Number(el.dataset.id));
                setStatus('Menyimpan urutan…', 'saving');

                fetch(reorderUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ order: ids })
                })
                .then((res) => {
                    const ct = res.headers.get('content-type') || '';
                    if (res.redirected || ct.indexOf('application/json') === -1) {
                        throw new Error(res.redirected
                            ? 'dialihkan (redirect) — sesi habis / belum login?'
                            : 'respons bukan JSON, HTTP ' + res.status);
                    }
                    return res.json().then((data) => {
                        if (!res.ok) {
                            throw new Error('HTTP ' + res.status + (data && data.message ? ' — ' + data.message : ''));
                        }
                        return data;
                    });
                })
                .then(() => setStatus('✓ Urutan tersimpan', 'saved'))
                .catch((err) => {
                    console.error('Simpan urutan gagal:', err);
                    setStatus('✗ Gagal menyimpan: ' + err.message, 'error');
                });
            }

            window.setWinnerOnly = function (onlyWinner) {
                winnerOnlyMode = Boolean(onlyWinner);
                applyFilter();
            };

            if (grid && window.Sortable) {
                Sortable.create(grid, {
                    animation: 150,
                    draggable: '.evidence-box',
                    handle: '.evidence-caption',
                    ghostClass: 'drag-ghost',
                    forceFallback: false,
                    onEnd: function () {
                        renumber();
                        clearTimeout(saveTimer);
                        saveTimer = setTimeout(saveOrder, 250);
                    }
                });
            } else if (grid) {
                setStatus('Drag & drop tidak aktif (library gagal dimuat)', 'error');
            }

            applyFilter();
        })();
    </script>
</body>
</html>