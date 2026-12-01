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
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
            align-items: center;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .shot-cell {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 210px;
            overflow: hidden;
        }
        .shot-cell img {
            max-width: 100%;
            max-height: 205px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .shot-placeholder {
            width: 100%;
            height: 120px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            color: #9ca3af;
            border: 1px dashed #e5e7eb;
            border-radius: 4px;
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
            .pair-row { gap: 18px; }
            .shot-cell { height: 195px; }
            .shot-cell img { max-height: 190px; }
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

        // Pisahkan tegas berdasarkan jenis: Kiri = Produk, Kanan = Nota
        $sorted = $attachments->sortBy(function ($a) {
            return [$a->created_at?->getTimestamp() ?? 0, $a->sort_order ?? 0, $a->id ?? 0];
        })->values();

        $products = $sorted->filter(fn ($a) => ($a->attachment_type ?? null) === 'product')->values();
        $invoices = $sorted->filter(fn ($a) => ($a->attachment_type ?? null) === 'invoice')->values();

        // Jika ada item yang belum punya attachment_type ('product'/'invoice'), pasangkan 2-per-2 (ganjil = produk, genap = nota)
        $untyped = $sorted->filter(fn ($a) => !in_array($a->attachment_type ?? null, ['product', 'invoice'], true))->values();
        foreach ($untyped as $uIdx => $uItem) {
            if ($uIdx % 2 === 0) {
                $products->push($uItem);
            } else {
                $invoices->push($uItem);
            }
        }

        $rowCount = max($products->count(), $invoices->count());
    @endphp

    <div class="toolbar">
        <div class="doc-meta">
            <strong>Dokumen Lampiran:</strong> Bukti Screenshot Harga Vendor (Kiri: Produk, Kanan: Nota)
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

    @if($rowCount > 0)
        <div class="pair-rows">
            @for($i = 0; $i < $rowCount; $i++)
                @php
                    $prod = $products->get($i);
                    $inv  = $invoices->get($i);
                @endphp

                <div class="pair-row">
                    {{-- KIRI: FOTO PRODUK --}}
                    <div class="shot-cell">
                        @if($prod)
                            <img src="{{ $resolveEvidenceUrl($prod) }}" alt="Produk #{{ $i + 1 }}">
                        @else
                            <div class="shot-placeholder">-</div>
                        @endif
                    </div>

                    {{-- KANAN: FOTO NOTA --}}
                    <div class="shot-cell">
                        @if($inv)
                            <img src="{{ $resolveEvidenceUrl($inv) }}" alt="Nota #{{ $i + 1 }}">
                        @else
                            <div class="shot-placeholder">-</div>
                        @endif
                    </div>
                </div>
            @endfor
        </div>
    @else
        <div class="empty-state">
            Belum ada lampiran gambar bukti harga yang tersimpan untuk pengajuan ini.
        </div>
    @endif
</body>
</html>