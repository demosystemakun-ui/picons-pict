<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>JSON & Log Viewer — PICONS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 text-slate-800 p-4 md:p-6">
    <div class="max-w-7xl mx-auto space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-xl shadow-sm border border-slate-200">
            <div>
                <h1 class="text-xl font-bold text-slate-900">JSON & Log Viewer</h1>
                <p class="text-xs text-slate-500">Uji endpoint, lihat respon JSON/error, dan pantau <code>storage/logs/laravel.log</code>.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ url()->previous() }}" class="px-3 py-1.5 text-sm rounded-lg border border-slate-300 bg-white hover:bg-slate-50">Kembali</a>
                <form action="{{ route('debug.clear-log') }}" method="POST" onsubmit="return confirm('Kosongkan laravel.log?')">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 text-sm rounded-lg bg-rose-600 text-white hover:bg-rose-700">Clear Log</button>
                </form>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
                {{ session('success') }}
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                <div class="text-xs text-slate-500">APP_ENV / DEBUG</div>
                <div class="text-sm font-semibold mt-1">{{ $appEnv }} / debug={{ $appDebug }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                <div class="text-xs text-slate-500">PHP Version</div>
                <div class="text-sm font-semibold mt-1">{{ $phpVersion }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                <div class="text-xs text-slate-500">Database</div>
                <div class="text-sm font-semibold mt-1 break-all">{{ $dbStatus }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                <div class="text-xs text-slate-500">Cloudflare R2</div>
                <div class="text-sm font-semibold mt-1 break-all">{{ $r2Status }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                <div class="text-xs text-slate-500">Log File Size</div>
                <div class="text-sm font-semibold mt-1">{{ $logSizeKb }} KB</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900">1. Request Tester</h2>
                    <button type="button" id="fillSampleBtn" class="text-xs px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700">
                        Isi Contoh Consumable Request
                    </button>
                </div>

                <div class="flex gap-2">
                    <select id="httpMethod" class="border border-slate-300 rounded-lg px-2.5 py-2 text-sm bg-white">
                        <option>GET</option>
                        <option selected>POST</option>
                        <option>PUT</option>
                        <option>PATCH</option>
                        <option>DELETE</option>
                    </select>
                    <input id="targetUri" type="text" value="/consumable-requests" placeholder="/consumable-requests"
                           class="flex-1 border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono">
                    <button type="button" id="sendBtn" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700">
                        Kirim
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">JSON Body / Query Params</label>
                    <textarea id="jsonPayload" rows="12"
                              class="w-full border border-slate-300 rounded-lg p-3 text-xs font-mono bg-slate-50 focus:bg-white"></textarea>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-3 flex flex-col">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900">2. Respon Server (JSON / Raw)</h2>
                    <span id="responseBadge" class="text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 font-mono">Belum dikirim</span>
                </div>

                <pre id="responseOutput"
                     class="flex-1 min-h-[280px] max-h-[420px] overflow-auto bg-slate-950 text-emerald-300 p-3.5 rounded-lg text-xs font-mono whitespace-pre-wrap">Klik "Kirim" untuk melihat respon JSON atau error dari server.</pre>
            </div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">3. Laravel Log (250 Baris Terakhir)</h2>
                <button type="button" onclick="window.location.reload()" class="text-xs px-3 py-1.5 rounded-lg border border-slate-300 hover:bg-slate-50">
                    Refresh Log
                </button>
            </div>
            <pre class="max-h-[450px] overflow-auto bg-slate-950 text-amber-200 p-4 rounded-lg text-xs font-mono whitespace-pre-wrap">{{ $logText !== '' ? $logText : 'Log kosong.' }}</pre>
        </div>
    </div>

    <script>
        const samplePayload = JSON.stringify({
            date: "2026-12-29",
            subject: "Test Consumable Request",
            general_note: "Uji coba simpan",
            request_by: "Nafahat",
            approved_by: "Takumi Nibe",
            verified_by: "Firman",
            items: [
                {
                    item_name: "Marker / Spidol",
                    brand: "Snowman",
                    type: "Boardmarker",
                    model: "AB-12",
                    capacity: null,
                    specs: "Hitam",
                    purpose_1: "Kebutuhan kantor",
                    purpose_2: "Operasional harian",
                    purpose_3: "Stok habis",
                    quantity: 2,
                    unit: "pcs"
                }
            ]
        }, null, 2);

        const payloadBox = document.getElementById('jsonPayload');
        payloadBox.value = samplePayload;

        document.getElementById('fillSampleBtn').addEventListener('click', () => {
            payloadBox.value = samplePayload;
        });

        document.getElementById('sendBtn').addEventListener('click', async () => {
            const method = document.getElementById('httpMethod').value;
            const uri = document.getElementById('targetUri').value.trim();
            const payload = payloadBox.value;
            const badge = document.getElementById('responseBadge');
            const output = document.getElementById('responseOutput');

            badge.textContent = 'Mengirim...';
            badge.className = 'text-xs px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-mono';

            try {
                const res = await fetch("{{ route('debug.run') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ method, uri, payload })
                });

                const data = await res.json();
                const statusCode = data.status ?? res.status;
                badge.textContent = `HTTP ${statusCode} ${data.is_json ? '• JSON' : '• TEXT/HTML'}`;
                badge.className = statusCode >= 200 && statusCode < 300
                    ? 'text-xs px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-mono'
                    : 'text-xs px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-mono';

                if (data.json_pretty) {
                    output.textContent = data.json_pretty;
                } else if (data.message) {
                    output.textContent = data.message + (data.trace ? "\n\n" + data.trace : '');
                } else {
                    output.textContent = data.raw_body ?? '(Kosong)';
                }
            } catch (err) {
                badge.textContent = 'Fetch Error';
                badge.className = 'text-xs px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-mono';
                output.textContent = err.message;
            }
        });
    </script>
</body>
</html>
