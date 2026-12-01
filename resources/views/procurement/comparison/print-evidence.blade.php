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
            margin-bottom: 12px;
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
        .columns-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px 22px;
            align-items: start;
        }
        .item-column {
            display: flex;
            flex-direction: column;
            gap: 12px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .shot-box {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 185px;
            overflow: hidden;
        }
        .shot-box img {
            max-width: 100%;
            max-height: 180px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .shot-empty {
            width: 100%;
            height: 110px;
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
            .doc-header { margin-bottom: 8px; padding-bottom: 5px; }
            .columns-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px 18px;
            }
            .item-column {
                gap: 8px;
            }
            .shot-box {
                height: 170px;
            }
            .shot-box img {
                max-height: 165px;
            }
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

        // Kelompokkan per vendor, lalu susun per item/produk: Foto Produk (atas) & Nota (bawah)
        $byVendor = $attachments->groupBy(function ($att) {
            return strtolower(trim((string) ($att->vendor?->vendor_name ?? $att->mode ?? 'default')));
        });

        $productColumns = [];

        foreach ($byVendor as $vendorKey => $vendorAtts) {
            $sortedAtts = $vendorAtts->sortBy(function ($a) {
                return [$a->created_at?->getTimestamp() ?? 0, $a->sort_order ?? 0, $a->id ?? 0];
            })->values();

            $explicitProducts = $sortedAtts->filter(fn ($a) => ($a->attachment_type ?? null) === 'product')->values();
            $explicitInvoices = $sortedAtts->filter(fn ($a) => ($a->attachment_type ?? null) === 'invoice')->values();
            $untyped = $sortedAtts->filter(fn ($a) => !in_array($a->attachment_type ?? null, ['product', 'invoice'], true))->values();

            if ($explicitProducts->count() > 0 || $explicitInvoices->count() > 0) {
                $pairMax = max($explicitProducts->count(), $explicitInvoices->count());
                for ($i = 0; $i < $pairMax; $i++) {
                    $productColumns[] = [
                        'product' => $explicitProducts->get($i),
                        'invoice' => $explicitInvoices->get($i),
                    ];
                }

                for ($u = 0; $u < $untyped->count(); $u += 2) {
                    $productColumns[] = [
                        'product' => $untyped->get($u),
                        'invoice' => $untyped->get($u + 1),
                    ];
                }
            } else {
                $batches = [];
                $currBatch = [];
                $prevTs = null;

                foreach ($untyped as $item) {
                    $ts = $item->created_at?->getTimestamp();
                    $sameBatch = !empty($currBatch)
                        && count($currBatch) < 2
                        && $ts !== null
                        && $prevTs !== null
                        && abs($ts - $prevTs) <= 15;

                    if (!$sameBatch) {
                        if (!empty($currBatch)) {
                            $batches[] = $currBatch;
                        }
                        $currBatch = [$item];
                    } else {
                        $currBatch[] = $item;
                    }
                    $prevTs = $ts;
                }

                if (!empty($currBatch)) {
                    $batches[] = $currBatch;
                }

                foreach ($batches as $b) {
                    $productColumns[] = [
                        'product' => $b[0] ?? null,
                        'invoice' => $b[1] ?? null,
                    ];
                }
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

    @if(count($productColumns) > 0)
        <div class="columns-grid">
            @foreach($productColumns as $col)
                @php
                    $prod = $col['product'];
                    $inv  = $col['invoice'];
                @endphp

                <div class="item-column">
                    {{-- ATAS: FOTO PRODUK --}}
                    @if($prod)
                        <div class="shot-box">
                            <img src="{{ $resolveEvidenceUrl($prod) }}" alt="Foto Produk">
                        </div>
                    @endif

                    {{-- BAWAH: FOTO NOTA --}}
                    @if($inv)
                        <div class="shot-box">
                            <img src="{{ $resolveEvidenceUrl($inv) }}" alt="Foto Nota">
                        </div>
                    @endif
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