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
            margin-bottom: 12px;
            padding-bottom: 8px;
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
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .doc-title {
            margin: 0 0 4px;
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .doc-meta {
            font-size: 10.5px;
            color: #374151;
            line-height: 1.4;
        }
        .evidence-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            align-items: start;
        }
        .evidence-card {
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 6px;
            background: #ffffff;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .evidence-top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 4px;
            margin-bottom: 5px;
            font-size: 9.5px;
        }
        .evidence-vendor {
            font-weight: 700;
            color: #111827;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .evidence-slot-badge {
            flex-shrink: 0;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 1px 6px;
            border-radius: 999px;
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
            height: 145px;
            background: #f9fafb;
            border: 1px solid #f3f4f6;
            border-radius: 4px;
            padding: 4px;
            overflow: hidden;
        }
        .evidence-image-box img {
            max-width: 100%;
            max-height: 136px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .evidence-caption {
            margin-top: 5px;
            font-size: 9px;
            color: #4b5563;
            line-height: 1.3;
        }
        .evidence-caption strong {
            color: #111827;
        }
        .file-name {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .empty-state {
            padding: 24px;
            text-align: center;
            border: 1px dashed #d1d5db;
            border-radius: 8px;
            font-size: 12px;
            color: #6b7280;
        }
        @media (max-width: 768px) {
            .evidence-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm;
            }
            .toolbar { display: none; }
            body { margin: 0; }
            .doc-header { margin-bottom: 8px; padding-bottom: 6px; }
            .evidence-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 8px;
            }
            .evidence-image-box {
                height: 135px;
            }
            .evidence-image-box img {
                max-height: 126px;
            }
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
    @endphp

    <div class="toolbar">
        <div class="doc-meta">
            <strong>Dokumen Lampiran:</strong> Bukti Screenshot Harga Vendor (Layout Ringkas Multi-Kolom)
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
        <div class="evidence-grid">
            @foreach($attachments as $index => $att)
                @php
                    $isProduct = ($att->attachment_type ?? 'invoice') === 'product';
                    $vendorLabel = $att->vendor?->vendor_name ?? strtoupper($att->mode ?? 'Vendor');
                @endphp
                <div class="evidence-card">
                    <div class="evidence-top-bar">
                        <span class="evidence-vendor" title="{{ $vendorLabel }}">#{{ $index + 1 }} • {{ $vendorLabel }}</span>
                        <span class="evidence-slot-badge {{ $isProduct ? 'badge-product' : 'badge-invoice' }}">
                            {{ $isProduct ? 'Produk' : 'Nota' }}
                        </span>
                    </div>

                    <div class="evidence-image-box">
                        <img src="{{ $resolveEvidenceUrl($att) }}" alt="{{ $att->original_name ?? 'Bukti #' . ($index + 1) }}">
                    </div>

                    <div class="evidence-caption">
                        <div class="file-name" title="{{ $att->original_name ?? basename($att->file_path) }}">
                            <strong>File:</strong> {{ $att->original_name ?? basename($att->file_path) }}
                        </div>
                        <div><strong>Upload:</strong> {{ optional($att->created_at)->format('d/m/Y H:i') ?: '-' }}</div>
                    </div>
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