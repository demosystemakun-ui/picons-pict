{{-- resources/views/procurement/reimbursement/print.blade.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Reimbursement {{ $reimbursement->number }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { margin: 0; background: #eee; }
        .sheet { width: 186mm; min-height: 273mm; margin: 10mm auto; padding: 0; background: #fff; }
        .crf, .crf table { font-size: 9.5px !important; }
        .toolbar { text-align: center; padding: 10px; font-family: Arial, sans-serif; }
        .toolbar button, .toolbar a { padding: 6px 14px; margin: 0 4px; cursor: pointer; }
        @media print {
            body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .toolbar { display: none; }
            .sheet { margin: 0; width: auto; min-height: 0; }
        }
    </style>
</head>
<body>
    @php
        $logoPath = public_path('logo/pict.png');
        $logoSrc = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : asset('logo/pict.png');
    @endphp

    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        <a href="{{ route('reimbursement.pdf', $reimbursement) }}?auto=1">Download PDF</a>
        <a href="{{ route('reimbursement.show', $reimbursement) }}">Back</a>
    </div>

    <div class="sheet">
        @include('procurement.reimbursement._document', ['logo' => $logoSrc])
    </div>

    <script>window.addEventListener('load', () => { if (location.search.includes('auto')) window.print(); });</script>
</body>
</html>