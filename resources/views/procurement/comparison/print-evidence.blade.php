<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Lampiran Bukti Gambar Harga - {{ $procurement->no }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 24px;
            color: #111827;
            background: #ffffff;
        }
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e5e7eb;
        }
        .btn-print {
            padding: 8px 16px;
            background: #0d9488;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 13px;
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
            gap: 16px;
            border-bottom: 2px solid #111827;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }
        .doc-title {
            margin: 0 0 6px;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .doc-meta {
            font-size: 12px;
            color: #374151;
            line-height: 1.55;
        }
        .vendor-pair-stack {
            display: flex;
            flex-direction: column;
            gap: 24px;
        }
        .pair-group {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 14px;
            background: #ffffff;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .pair-group-title {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 1px solid #e5e7eb;
        }
        .pair-vertical {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .evidence-card {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 10px;
            background: #ffffff;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .evidence-slot-badge {
            display: inline-block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 2px 8px;
            border-radius: 999px;
            margin-bottom: 8px;
        }
        .badge-product {
            background: #e0e7ff;
            color: #3730a3;
        }
        .badge-invoice {
            background: #ccfbf1;
            color: #115e59;
        }
        .evidence-image-box {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 220px;
            max-height: 360px;
            background: #f9fafb;
            border: 1px solid #f3f4f6;
            border-radius: 6px;
            padding: 6px;
            overflow: hidden;
        }
        .evidence-image-box img {
            max-width: 100%;
            max-height: 340px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .evidence-caption {
            margin-top: 8px;
            font-size: 11px;
            color: #4b5563;
            line-height: 1.45;
        }
        .evidence-caption strong {
            color: #111827;
        }
        .empty-state {
            padding: 28px;
            text-align: center;
            border: 1px dashed #d1d5db;
            border-radius: 8px;
            font-size: 13px;
            color: #6b7280;
        }
        @media print {
            .toolbar { display: none; }
            body { margin: 0; }
            .vendor-pair-stack { gap: 18px; }
        }
    </style>
</head>
<body>
    @php
        $attachments = $procurement->attachments ?? collect();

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

        $groupedByVendor = $attachments->groupBy(function ($att) {
            return $att->procurement_vendor_id
                ?? ($att->vendor?->vendor_name ?? ($att->mode ?? 'default'));
        });

        $runningNumber = 0;
    @endphp

    <div class="toolbar">
        <div class="doc-meta">
            <strong>Dokumen Lampiran:</strong> Bukti Screenshot Harga Vendor (Produk di Atas, Nota di Bawah)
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

    @if($attachments->count() > 0)
        <div class="vendor-pair-stack">
            @foreach($groupedByVendor as $groupKey => $groupItems)
                @php
                    $products = $groupItems->filter(fn ($a) => ($a->attachment_type ?? 'invoice') === 'product')->values();
                    $invoices = $groupItems->filter(fn ($a) => ($a->attachment_type ?? 'invoice') !== 'product')->values();

                    $pairCount = max($products->count(), $invoices->count());
                    $firstAtt = $groupItems->first();
                    $groupLabel = $firstAtt?->vendor?->vendor_name ?? (is_string($groupKey) && !is_numeric($groupKey) ? strtoupper($groupKey) : 'Vendor');
                @endphp

                @for($p = 0; $p < $pairCount; $p++)
                    @php
                        $prodAtt = $products->get($p);
                        $invAtt  = $invoices->get($p);
                    @endphp

                    <div class="pair-group">
                        <div class="pair-group-title">
                            {{ $groupLabel }} — Set #{{ $p + 1 }} (Foto Produk di Atas &amp; Nota di Bawah)
                        </div>

                        <div class="pair-vertical">
                            {{-- ATAS: FOTO PRODUK --}}
                            @if($prodAtt)
                                @php $runningNumber++; @endphp
                                <div class="evidence-card">
                                    <span class="evidence-slot-badge badge-product">Atas • Screenshot Barang / Produk</span>
                                    <div class="evidence-image-box">
                                        <img src="{{ $resolveEvidenceUrl($prodAtt) }}" alt="{{ $prodAtt->original_name ?? 'Produk #' . $runningNumber }}">
                                    </div>
                                    <div class="evidence-caption">
                                        <div>
                                            <strong>Lampiran #{{ $runningNumber }}</strong>
                                            — Vendor: <strong>{{ $prodAtt->vendor?->vendor_name ?? $groupLabel }}</strong>
                                        </div>
                                        <div>Nama File: {{ $prodAtt->original_name ?? basename($prodAtt->file_path) }}</div>
                                        <div>Diunggah: {{ optional($prodAtt->created_at)->format('d/m/Y H:i') ?: '-' }}</div>
                                    </div>
                                </div>
                            @endif

                            {{-- BAWAH: FOTO NOTA / CHECKOUT --}}
                            @if($invAtt)
                                @php $runningNumber++; @endphp
                                <div class="evidence-card">
                                    <span class="evidence-slot-badge badge-invoice">Bawah • Screenshot Nota / Checkout</span>
                                    <div class="evidence-image-box">
                                        <img src="{{ $resolveEvidenceUrl($invAtt) }}" alt="{{ $invAtt->original_name ?? 'Nota #' . $runningNumber }}">
                                    </div>
                                    <div class="evidence-caption">
                                        <div>
                                            <strong>Lampiran #{{ $runningNumber }}</strong>
                                            — Vendor: <strong>{{ $invAtt->vendor?->vendor_name ?? $groupLabel }}</strong>
                                        </div>
                                        <div>Nama File: {{ $invAtt->original_name ?? basename($invAtt->file_path) }}</div>
                                        <div>Diunggah: {{ optional($invAtt->created_at)->format('d/m/Y H:i') ?: '-' }}</div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endfor
            @endforeach
        </div>
    @else
        <div class="empty-state">
            Belum ada lampiran gambar bukti harga yang tersimpan untuk pengajuan ini.
        </div>
    @endif
</body>
</html>