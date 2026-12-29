<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiVisionService
{
    /** Maksimal gambar per request ke Gemini. */
    private const MAX_IMAGES_PER_REQUEST = 4;

    /** Maksimal ukuran file mentah per request (base64 menambah ±33%, batas Gemini 20 MB). */
    private const MAX_BYTES_PER_REQUEST = 10 * 1024 * 1024;

    /** Jumlah request yang dikirim paralel sekaligus. */
    private const POOL_SIZE = 5;

    /** Kompres hanya jika ukuran file mentah melebihi batas ini (1.5 MB). */
    private const COMPRESS_THRESHOLD_BYTES = 1_500_000;

    private string $apiKey;
    private string $baseUrl;
    private string $model;
    private ?string $fallbackModel;
    private int $timeoutSeconds;
    private int $connectTimeoutSeconds;
    private ?string $proxy;
    private bool $forceIpv4;

    public function __construct()
    {
        $this->apiKey = (string) (config('services.gemini.api_key') ?: env('GEMINI_API_KEY', ''));
        $this->model  = (string) (
            config('services.gemini.model')
            ?: config('services.gemini.vision_model')
            ?: env('GEMINI_MODEL')
            ?: env('GEMINI_VISION_MODEL')
            ?: 'gemini-1.5-flash'
        );

        $fallback = (string) (config('services.gemini.fallback_model') ?: env('GEMINI_FALLBACK_MODEL', ''));
        $this->fallbackModel = ($fallback !== '' && $fallback !== $this->model) ? $fallback : null;

        $this->timeoutSeconds        = max((int) (config('services.gemini.timeout') ?: env('GEMINI_TIMEOUT', 35)), 10);
        $this->connectTimeoutSeconds = max((int) (config('services.gemini.connect_timeout') ?: env('GEMINI_CONNECT_TIMEOUT', 10)), 5);

        $configuredBaseUrl = trim((string) (config('services.gemini.base_url') ?: env('GEMINI_BASE_URL', '')));
        $this->baseUrl = $configuredBaseUrl !== ''
            ? rtrim($configuredBaseUrl, '/')
            : 'https://generativelanguage.googleapis.com/v1beta/models';

        $configuredProxy = trim((string) (config('services.gemini.proxy') ?: env('GEMINI_PROXY', '')));
        $this->proxy     = $configuredProxy !== '' ? $configuredProxy : null;

        $this->forceIpv4 = filter_var(
            config('services.gemini.force_ipv4', env('GEMINI_FORCE_IPV4', false)),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    /**
     * @param  array        $screenshots  UploadedFile[] (indeks = urutan upload)
     * @param  string       $mode         'monotaro' | 'shopee' | 'others' | 'auto'
     * @param  array|null   $groupKeys    [indeks gambar => group_key] dari EvidenceClassifier.
     * @param  bool         $catalogMode  true = ekstrak rating bintang, terjual & ulasan (PR manual/katalog); false = checkout akhir saja.
     */
    public function extractVendors(
        array $screenshots,
        string $mode = 'auto',
        ?array $groupKeys = null,
        bool $catalogMode = false
    ): array {
        if (empty($this->apiKey)) {
            throw new \RuntimeException('GEMINI_API_KEY belum di-set di .env');
        }

        $prompt = $this->promptFor($mode, $catalogMode);
        $chunks = $this->buildChunks($screenshots, $groupKeys);

        if (count($chunks) === 0) {
            return [];
        }

        if (count($chunks) === 1) {
            return $this->requestWithRetry($this->filesOf($screenshots, $chunks[0]), $prompt, $mode);
        }

        $all = [];

        foreach (array_chunk($chunks, self::POOL_SIZE, true) as $batch) {
            $payloads = [];
            foreach ($batch as $n => $indices) {
                $payloads[$n] = $this->buildPayload($prompt, $this->filesOf($screenshots, $indices));
            }

            $url            = $this->url($this->model);
            $timeout        = $this->timeoutSeconds;
            $connectTimeout = $this->connectTimeoutSeconds;
            $clientOptions  = $this->buildClientOptions($this->forceIpv4);

            $responses = Http::pool(function (Pool $pool) use ($payloads, $url, $timeout, $connectTimeout, $clientOptions) {
                $requests = [];
                foreach ($payloads as $n => $payload) {
                    $req = $pool->as((string) $n)
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withHeaders(['x-goog-api-key' => $this->apiKey]);

                    if (!empty($clientOptions)) {
                        $req = $req->withOptions($clientOptions);
                    }

                    $requests[] = $req->post($url, $payload);
                }
                return $requests;
            });

            foreach ($batch as $n => $indices) {
                $res     = $responses[(string) $n] ?? null;
                $vendors = ($res instanceof Response && $res->successful()) ? $this->parseVendors($res) : null;

                if ($vendors === null) {
                    Log::warning("Gemini chunk #{$n} gagal di jalur paralel, mencoba ulang berurutan.");
                    $vendors = $this->requestWithRetry($this->filesOf($screenshots, $indices), $prompt, $mode);
                }

                $all = array_merge($all, $vendors);
            }
        }

        return $all;
    }

    private function buildChunks(array $screenshots, ?array $groupKeys): array
    {
        $units = [];

        foreach ($screenshots as $i => $file) {
            $key = $groupKeys[$i] ?? null;

            if ($key === null || $key === '') {
                $units[] = [$i];
            } else {
                $units['g_' . $key][] = $i;
            }
        }

        $chunks  = [];
        $current = [];
        $count   = 0;
        $bytes   = 0;

        foreach ($units as $indices) {
            $unitCount = count($indices);
            $unitBytes = 0;
            foreach ($indices as $i) {
                $unitBytes += (int) $screenshots[$i]->getSize();
            }

            $overflow = ($count + $unitCount > self::MAX_IMAGES_PER_REQUEST)
                || ($bytes + $unitBytes > self::MAX_BYTES_PER_REQUEST);

            if ($current !== [] && $overflow) {
                $chunks[] = $current;
                $current  = [];
                $count    = 0;
                $bytes    = 0;
            }

            $current = array_merge($current, $indices);
            $count  += $unitCount;
            $bytes  += $unitBytes;
        }

        if ($current !== []) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    private function filesOf(array $screenshots, array $indices): array
    {
        return array_values(array_map(fn ($i) => $screenshots[$i], $indices));
    }

    private function promptFor(string $mode, bool $catalogMode = false): string
    {
        return match ($mode) {
            'monotaro'         => $this->buildMonotaroPrompt($catalogMode),
            'others', 'shopee' => $this->buildOthersPrompt($catalogMode),
            default            => $this->buildGenericPrompt($catalogMode),
        };
    }

    private function url(string $model): string
    {
        return rtrim($this->baseUrl, '/') . "/{$model}:generateContent";
    }

        private function buildClientOptions(bool $forceIpv4 = false): array
    {
        $options = [];

        if ($this->proxy !== null) {
            $options['proxy'] = $this->proxy;
        }

        if ($forceIpv4) {
            $options['force_ip_resolve'] = 'v4';
        }

        // InfinityFree gagal resolve *.workers.dev, jadi IP Cloudflare diberikan langsung.
        $host = (string) parse_url($this->baseUrl, PHP_URL_HOST);
        if (str_ends_with($host, '.workers.dev')) {
            $options['curl'] = [
                CURLOPT_RESOLVE => [
                    $host . ':443:104.21.28.40,172.67.144.17',
                ],
            ];
        }

        return $options;
    }

    private function buildPayload(string $prompt, array $files): array
    {
        $parts = [['text' => $prompt]];

        foreach ($files as $file) {
            [$binary, $mimeType] = $this->prepareImageForVision($file);

            $parts[] = [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data'      => base64_encode($binary),
                ],
            ];
        }

        return [
            'contents'         => [['parts' => $parts]],
            'generationConfig' => [
                'temperature'      => 0.1,
                'responseMimeType' => 'application/json',
            ],
        ];
    }

    private function prepareImageForVision($file): array
    {
        $realPath = $file->getRealPath();
        $mimeType = $file->getMimeType() ?: 'image/jpeg';

        if (! $realPath || ! is_readable($realPath)) {
            return ['', $mimeType];
        }

        $raw = @file_get_contents($realPath);
        if ($raw === false) {
            return ['', $mimeType];
        }

        if (strlen($raw) > self::COMPRESS_THRESHOLD_BYTES && function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $src = @imagecreatefromstring($raw);
            if ($src !== false) {
                $w = imagesx($src);
                $h = imagesy($src);
                $maxDim = 1280;

                if ($w > $maxDim || $h > $maxDim) {
                    $ratio = min($maxDim / $w, $maxDim / $h);
                    $nw = max(1, (int) round($w * $ratio));
                    $nh = max(1, (int) round($h * $ratio));

                    $dst = imagecreatetruecolor($nw, $nh);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    imagedestroy($src);
                    $src = $dst;
                }

                ob_start();
                imagejpeg($src, null, 80);
                $compressed = (string) ob_get_clean();
                imagedestroy($src);

                if ($compressed !== '') {
                    return [$compressed, 'image/jpeg'];
                }
            }
        }

        return [$raw, $mimeType];
    }

    private function parseVendors(Response $response): ?array
    {
        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        $text = trim(str_replace(['```json', '```'], '', $text));

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            Log::warning('Gemini response bukan JSON', ['raw' => $text]);
            return null;
        }

        $vendors = $decoded['vendors'] ?? $decoded;

        return array_values(array_filter($vendors, fn ($v) => is_array($v)));
    }

    private function requestWithRetry(array $files, string $prompt, string $mode): array
    {
        $payload = $this->buildPayload($prompt, $files);

        $modelsToTry = [$this->model];
        if ($this->fallbackModel !== null) {
            $modelsToTry[] = $this->fallbackModel;
        }

        $lastException = null;
        $useIpv4       = $this->forceIpv4;

        foreach ($modelsToTry as $currentModel) {
            $maxRetries = 2;
            $retryDelay = 2;

            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $request = Http::connectTimeout($this->connectTimeoutSeconds)
                        ->timeout($this->timeoutSeconds)
                        ->withHeaders([
                            'Content-Type'   => 'application/json',
                            'x-goog-api-key' => $this->apiKey,
                        ]);

                    $clientOptions = $this->buildClientOptions($useIpv4);
                    if (!empty($clientOptions)) {
                        $request = $request->withOptions($clientOptions);
                    }

                    $response = $request->post($this->url($currentModel), $payload);

                } catch (\Throwable $e) {
                    Log::warning("Koneksi Gemini gagal (Model: {$currentModel}, Attempt: {$attempt}): " . $e->getMessage());
                    $lastException = new \RuntimeException($e->getMessage(), 0, $e);

                    if ($attempt < $maxRetries) {
                        sleep($retryDelay);
                        $retryDelay *= 2;
                        continue;
                    }
                    break;
                }

                if ($response->failed()) {
                    $body    = $response->json() ?: $response->body();
                    $status  = $response->status();
                    $message = data_get($body, 'error.message') ?? 'Gemini API gagal: ' . $status;

                    if (str_contains(strtolower((string) $message), 'location is not supported')) {
                        if (!$useIpv4) {
                            Log::warning('Gemini API menolak lokasi IP default, mencoba ulang via IPv4.', [
                                'model' => $currentModel,
                            ]);
                            $useIpv4 = true;
                            $this->forceIpv4 = true;
                            $attempt--;
                            $maxRetries = max($maxRetries, 1);
                            continue;
                        }

                        throw new \RuntimeException(
                            'Gagal: IP Address server/proxy Anda tidak didukung oleh Google Gemini. Atur GEMINI_PROXY atau GEMINI_BASE_URL (region yang didukung) di .env lalu jalankan php artisan config:clear, atau gunakan form input manual.'
                        );
                    }

                    $retryable = in_array($status, [429, 500, 503], true)
                        || str_contains(strtolower((string) $message), 'high demand');

                    if ($retryable) {
                        Log::warning("Gemini API sibuk (Model: {$currentModel}, Status: {$status}, Attempt: {$attempt}).");
                        $lastException = new \RuntimeException($message);

                        if ($attempt < $maxRetries) {
                            sleep($retryDelay);
                            $retryDelay *= 2;
                            continue;
                        }

                        break;
                    }

                    Log::error('Gemini API error', [
                        'status' => $status,
                        'model'  => $currentModel,
                        'mode'   => $mode,
                        'body'   => $body,
                    ]);
                    throw new \RuntimeException($message);
                }

                return $this->parseVendors($response) ?? [];
            }

            Log::warning("Model {$currentModel} gagal setelah {$maxRetries} percobaan.");
        }

        throw new \RuntimeException(
            'Server AI sedang sibuk atau koneksi timeout. Silakan coba beberapa saat lagi. Detail: ' . ($lastException?->getMessage() ?? 'Unknown error')
        );
    }

    private function buildMonotaroPrompt(bool $catalogMode = false): string
    {
        $metricRule = $catalogMode
            ? 'EKSTRAK rating_star (0-5), sold_count (konversi "Terjual > 5" -> 5, "10RB+" -> 10000), dan review_count (jumlah ulasan/penilaian) jika terlihat pada halaman produk.'
            : 'Fokus utama adalah membandingkan TOTAL AKHIR bersih antar vendor/kanal. JANGAN ekstrak rating bintang, jumlah terjual, atau jumlah penilaian.';

        $metricFields = $catalogMode
            ? "\n- rating_star: rating bintang (0-5, default 0)\n- sold_count: jumlah terjual (angka bulat, default 0)\n- review_count: jumlah ulasan (angka bulat, default 0)"
            : '';

        $metricJson = $catalogMode
            ? ",\n      \"rating_star\": 0,\n      \"sold_count\": 0,\n      \"review_count\": 0"
            : '';

        return <<<PROMPT
Kamu adalah AI yang menganalisis screenshot halaman checkout / produk dari **monotaro.id** (Monotaro Indonesia).
{$metricRule}
JANGAN masukkan proteksi atau asuransi (Proteksi Kerusakan, Proteksi Elektronik, Asuransi Pengiriman) ke dalam items maupun total_price.

Ekstrak data berikut:
- vendor_name: "Monotaro"
- marketplace: "Monotaro"
- company_name: "PT Monotaro Indonesia"
- store_url: URL Monotaro jika terlihat
- subtotal: "Subtotal Sebelum PPN" atau harga produk (angka bulat)
- shipping_cost: "Biaya Pengiriman" (angka bulat)
- discount_voucher: diskon/voucher (angka positif, default 0)
- tax_ppn: "PPN" (angka bulat, default 0)
- total_before_tax: subtotal + shipping_cost - discount_voucher
- total_price: "Total Pesanan" atau harga/subtotal (angka bulat akhir, tanpa proteksi)
- tax_note: "Exclude Tax" atau "Include Tax"
- payment_method: metode pembayaran jika terlihat
- payment_bank: bank/VA jika terlihat
- estimated_delivery: estimasi pengiriman/waktu persiapan jika terlihat
- notes: info penting (nomor PO, promo, dll){$metricFields}
- items: daftar produk non-proteksi (product_name, variant, sku, quantity, unit_price, subtotal, stock_status, weight)

Balas HANYA dengan JSON MURNI (tanpa markdown):
{
  "vendors": [
    {
      "vendor_name": "Monotaro",
      "marketplace": "Monotaro",
      "company_name": "PT Monotaro Indonesia",
      "store_url": "https://www.monotaro.id",
      "subtotal": 0,
      "shipping_cost": 0,
      "discount_voucher": 0,
      "tax_ppn": 0,
      "total_before_tax": 0,
      "total_price": 0,
      "tax_note": "Exclude Tax",
      "payment_method": null,
      "payment_bank": null,
      "estimated_delivery": null,
      "notes": null{$metricJson},
      "items": [
        {
          "product_name": "...",
          "variant": null,
          "sku": null,
          "quantity": 1,
          "unit_price": 0,
          "subtotal": 0,
          "stock_status": null,
          "weight": null
        }
      ]
    }
  ]
}

ATURAN:
1. Semua harga HARUS angka bulat (integer), tanpa titik/koma/Rp.
2. Proteksi/asuransi WAJIB dikecualikan dari items dan total_price.
3. Jika beberapa screenshot dari Monotaro, GABUNG jadi 1 vendor (merge items).
4. Jangan tambahkan apapun di luar JSON.
PROMPT;
    }

    private function buildOthersPrompt(bool $catalogMode = false): string
    {
        $metricRule = $catalogMode
            ? '- EKSTRAK rating_star (0-5), sold_count (konversi "10RB+" -> 10000, "1,5RB" -> 1500), dan review_count (konversi "15RB Penilaian" -> 15000) jika terlihat pada halaman produk.'
            : '- JANGAN ekstrak rating bintang, jumlah terjual, atau jumlah penilaian.';

        $metricFields = $catalogMode
            ? "\n- rating_star: rating bintang (0-5, default 0)\n- sold_count: jumlah terjual (angka bulat, default 0)\n- review_count: jumlah penilaian/ulasan (angka bulat, default 0)"
            : '';

        $metricJson = $catalogMode
            ? ",\n      \"rating_star\": 0,\n      \"sold_count\": 0,\n      \"review_count\": 0"
            : '';

        return <<<PROMPT
Kamu adalah AI yang menganalisis screenshot halaman checkout / produk dari marketplace Indonesia **SELAIN Monotaro** (Shopee, Tokopedia, Lazada, Bukalapak, Blibli, dll).

Fokus utama adalah membandingkan kandidat barang / TOTAL AKHIR bersih antar vendor/kanal.
{$metricRule}
- WAJIB MENGECUALIKAN proteksi/asuransi: baris "Proteksi Kerusakan +", "Proteksi Elektronik", "Proteksi Kualitas Produk", "Asuransi Pengiriman", maupun "Total Proteksi Produk" TIDAK boleh masuk ke `items` dan TIDAK boleh ikut dihitung dalam `total_price`.

Ekstrak data berikut:
- vendor_name: "Shopee" (jika mode Shopee / semua screenshot checkout Shopee) atau nama marketplace/vendor
- marketplace: "Shopee" / "Tokopedia" / "Lazada" / "Bukalapak" / "Blibli"
- company_name: nama PT/CV jika terlihat
- store_url: URL jika terlihat
- subtotal: total harga produk sebelum ongkir & proteksi (angka bulat)
- shipping_cost: total ongkir / pengiriman setelah diskon ongkir jika terlihat (angka bulat)
- discount_voucher: total diskon/voucher/promo (angka positif, default 0)
- tax_ppn: PPN / biaya layanan jika dipisah (angka bulat, default 0)
- total_before_tax: subtotal + shipping_cost - discount_voucher
- total_price: total akhir bersih TANPA proteksi (angka bulat)
- tax_note: "Include Tax" atau "Exclude Tax"
- payment_method: metode pembayaran jika terlihat
- payment_bank: bank/VA/QRIS jika terlihat
- estimated_delivery: rentang tanggal/estimasi kirim jika terlihat (mis. "16 - 19 Des")
- notes: catatan ringkas{$metricFields}
- items: daftar produk pesanan saja (tanpa proteksi/asuransi)

Balas HANYA dengan JSON MURNI (tanpa markdown):
{
  "vendors": [
    {
      "vendor_name": "Shopee",
      "marketplace": "Shopee",
      "company_name": null,
      "store_url": null,
      "subtotal": 0,
      "shipping_cost": 0,
      "discount_voucher": 0,
      "tax_ppn": 0,
      "total_before_tax": 0,
      "total_price": 0,
      "tax_note": "Include Tax",
      "payment_method": null,
      "payment_bank": null,
      "estimated_delivery": null,
      "notes": null{$metricJson},
      "items": [
        {
          "product_name": "...",
          "variant": null,
          "sku": null,
          "quantity": 1,
          "unit_price": 0,
          "subtotal": 0,
          "stock_status": null,
          "weight": null
        }
      ]
    }
  ]
}

ATURAN PENTING:
1. Semua harga HARUS angka bulat (integer), tanpa titik/koma/Rp.
2. Proteksi/asuransi WAJIB dikecualikan dari items dan total_price.
3. Jika beberapa screenshot berasal dari checkout/kanal yang sama, GABUNG jadi 1 entry.
4. Jangan tambahkan apapun di luar JSON.
PROMPT;
    }

    private function buildGenericPrompt(bool $catalogMode = false): string
    {
        $metricLine = $catalogMode
            ? 'Ekstrak juga rating_star (0-5), sold_count (angka bulat), dan review_count (angka bulat) jika terlihat.'
            : 'Abaikan rating bintang, jumlah terjual, dan penilaian.';

        $metricJson = $catalogMode
            ? ",\n      \"rating_star\": 0,\n      \"sold_count\": 0,\n      \"review_count\": 0"
            : '';

        return <<<PROMPT
Kamu adalah AI yang menganalisis screenshot checkout / produk marketplace Indonesia.
{$metricLine}
Kecualikan proteksi/asuransi (Proteksi Kerusakan, Proteksi Elektronik, Asuransi, Total Proteksi Produk) dari items dan total_price.

Balas HANYA dengan JSON MURNI:
{
  "vendors": [
    {
      "vendor_name": "...",
      "marketplace": "...",
      "subtotal": 0,
      "shipping_cost": 0,
      "discount_voucher": 0,
      "tax_ppn": 0,
      "total_before_tax": 0,
      "total_price": 0,
      "tax_note": "Include Tax",
      "estimated_delivery": null,
      "notes": null{$metricJson},
      "items": [
        {
          "product_name": "...",
          "variant": null,
          "sku": null,
          "quantity": 1,
          "unit_price": 0,
          "subtotal": 0,
          "stock_status": null,
          "weight": null
        }
      ]
    }
  ]
}

ATURAN: harga angka bulat tanpa proteksi, weight angka tanpa "kg", gabung vendor/kanal yang sama, jangan tambahkan apapun di luar JSON.
PROMPT;
    }
}