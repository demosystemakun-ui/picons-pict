<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cabinet QR - {{ $department->name }}</title>
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/logo-pict.png') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('images/logo-pict.png') }}?v=2">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; background: #e9edf1; color: #000; padding: 24px; }
        .toolbar { display: flex; justify-content: center; gap: 12px; margin-bottom: 24px; }
        .btn { border: 1px solid #0b3a5b; border-radius: 6px; padding: 10px 20px; font-size: 14px; cursor: pointer; text-decoration: none; background: #fff; color: #0b3a5b; }
        .btn-primary { background: #0b3a5b; color: #fff; }
        .label { width: 105mm; max-width: 100%; margin: 0 auto; background: #fff; border: 3px solid #0b3a5b; text-align: center; }
        .label-head { background: #0b3a5b; color: #fff; padding: 16px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .label-head h1 { font-size: 26px; overflow-wrap: anywhere; }
        .label-head p { font-size: 13px; margin-top: 4px; }
        #qrcode { width: 70mm; max-width: 80%; margin: 24px auto 16px; }
        #qrcode img, #qrcode canvas { width: 100%; height: auto; }
        .instruction { font-size: 16px; font-weight: bold; padding: 0 16px; }

        @media print {
            @page { size: A4 portrait; margin: 15mm; }
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .label { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('inventory.stock.index') }}" class="btn">Back</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print QR</button>
    </div>

    <div class="label">
        <div class="label-head">
            <h1>{{ $department->name }}</h1>
            <p>Inventory Cabinet</p>
        </div>

        <div id="qrcode"></div>

        <p class="instruction">Scan to take items from this cabinet</p>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const box = document.getElementById('qrcode');

        if (typeof QRCode === 'undefined') {
            box.textContent = 'QR failed to load. Check your internet connection and reload.';
        } else {
            new QRCode(box, {
                text: @json($scanUrl),
                width: 600,
                height: 600,
                correctLevel: QRCode.CorrectLevel.M
            });
        }
    </script>
</body>
</html>