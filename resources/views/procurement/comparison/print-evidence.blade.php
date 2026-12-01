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
        .btn-print:hover { background: #0f766e; }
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

        /* Satu kartu = satu produk: foto produk di atas, nota di bawah */
        .group-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            align-items: start;
        }
        .group-card {
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 6px;
            background: #ffffff;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .group-title {
            font-size: 10px;
            font-weight: 700;
            line-height: 1.3;
            min-height: 26px;
            margin-bottom: 4px;
            padding-bottom: 4px;
            border-bottom: 1px solid #e5e7eb;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .review-chip {
            display: inline-block;
            margin-left: 4px;
            padding: 0 5px;
            border-radius: 999px;
            background: #fef3c7;
            color: #92400e;
            font-size: 8px;
            font-weight: 700;
            vertical-align: middle;
        }
        .slot-label {
            display: inline-block;
            margin: 4px 0 3px;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 1px 6px;
            border-radius: 999px;
        }
        .badge-product { background: #e0e7ff; color: #3730a3; }
        .badge-invoice { background: #ccfbf1; color: #115e59; }
        .evidence-image-box {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 150px;
            background: #f9fafb;
            border: 1px solid #f3f4f6;
            border-radius: 4px;
            padding: 3px;
            margin-bottom: 3px;
            overflow: hidden;
        }
        .evidence-image-box img {
            max-width: 100%;
            max-height: 142px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .slot-empty {
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 9px;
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
        @media (max-width: 768px) {
            .group-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            .toolbar, .no-print { display: none !important; }
            body { margin: 0; }
            .doc-header { margin-bottom: 8px; padding-bottom: 6px; }
            .group-grid { grid-template-columns: repeat(3, 1fr); gap: 8px; }
            .evidence-image-box { height: 118px; }
            .evidence-image-box img { max-height: 110px; }
            .slot-empty { height: 44px; }
        }
    </style>
</head>
<body>
    @php
        $attachments = ($procurement->attachments ?? collect())->sortBy('sort_order')->values();

        $isProductAtt = fn ($a) => ($a->attachment_type ?? 'invoice') === 'product';

        $makeGroup = function ($items, string $fallbackLabel, bool $review = false) use ($isProductAtt) {
            return [
                'label'   => $items->pluck('group_label')->filter()->first() ?? $fallbackLabel,
                'order'   => $items->min('sort_order') ?? 0,
                'review'  => $review || $items->contains(fn ($a) => (bool) ($a->needs_review ?? false)),
                'product' => $items->filter($isProductAtt)->values(),
                'invoice' => $items->reject($isProductAtt)->values(),
            ];
        };

        $groups = collect();

        // 1) Lampiran yang sudah dikelompokkan otomatis (group_key terisi)
        $withKey = $attachments->filter(fn ($a) => !empty($a->group_key))->groupBy('group_key');
        foreach ($withKey as $items) {
            $groups->push($makeGroup($items, 'Produk'));
        }

        // 2) Lampiran lama tanpa group_key: pasangkan menurut urutan upload
        //    (produk ke-1 + nota ke-1, dst.) dan tandai "Periksa pasangan"
        $legacy         = $attachments->filter(fn ($a) => empty($a->group_key))->unique('file_path')->values();
        $legacyProducts = $legacy->filter($isProductAtt)->values();
        $legacyInvoices = $legacy->reject($isProductAtt)->values();
        $pairCount      = max($legacyProducts->count(), $legacyInvoices->count());

        for ($i = 0; $i < $pairCount; $i++) {
            $pair = collect([$legacyProducts->get($i), $legacyInvoices->get($i)])->filter()->values();
            $groups->push($makeGroup($pair, 'Pasangan ' . ($i + 1), true));
        }

        $groups = $groups->sortBy('order')->values();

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
            <strong>Dokumen Lampiran:</strong> Bukti Screenshot Harga Vendor (per produk: foto produk di atas, nota di bawah)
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
            <div><strong>Jumlah Lampiran:</strong> {{ $attachments->count() }} gambar ({{ $groups->count() }} kelompok)</div>
            <div><strong>Tanggal Cetak:</strong> {{ now()->format('d/m/Y H:i') }}</div>
        </div>
    </div>

    @if($groups->count() > 0)
        <div class="group-grid">
            @foreach($groups as $group)
                <div class="group-card">
                    <div class="group-title" title="{{ $group['label'] }}">
                        {{ $loop->iteration }}. {{ $group['label'] }}
                        @if($group['review'])
                            <span class="review-chip no-print">Periksa pasangan</span>
                        @endif
                    </div>

                    {{-- ATAS: Foto Produk --}}
                    <span class="slot-label badge-product">Foto Produk</span>
                    @forelse($group['product'] as $att)
                        <div class="evidence-image-box">
                            <img src="{{ $resolveEvidenceUrl($att) }}" alt="{{ $att->original_name }}">
                        </div>
                    @empty
                        <div class="slot-empty">Belum ada foto produk</div>
                    @endforelse

                    {{-- BAWAH: Nota / Checkout --}}
                    <span class="slot-label badge-invoice">Nota / Checkout</span>
                    @forelse($group['invoice'] as $att)
                        <div class="evidence-image-box">
                            <img src="{{ $resolveEvidenceUrl($att) }}" alt="{{ $att->original_name }}">
                        </div>
                    @empty
                        <div class="slot-empty">Belum ada nota</div>
                    @endforelse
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