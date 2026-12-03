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
     */
    public function extractVendors(array $screenshots, string $mode = 'auto', ?array $groupKeys = null): array
    {
        if (empty($this->apiKey)) {
            throw new \RuntimeException('GEMINI_API_KEY belum di-set di .env');
        }

        $prompt = $this->promptFor($mode);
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

    private function promptFor(string $mode): string
    {
        return match ($mode) {
            'monotaro'         => $this->buildMonotaroPrompt(),
            'others', 'shopee' => $this->buildOthersPrompt(),
            default            => $this->buildGenericPrompt(),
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

        if ($forceIpv4 && defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $options['curl'] = [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4];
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

                    // Dual-stack servers often have IPv6 geo-flagged by Google while IPv4 succeeds; retry once over IPv4 before failing.
                    if (str_contains(strtolower((string) $message), 'location is not supported')) {
                        if (!$useIpv4 && defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
                            Log::warning('Gemini API menolak lokasi IP default, mencoba ulang via IPv4.', [
                                'model' => $currentModel,
                            ]);
                            $useIpv4 = true;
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

    private function buildMonotaroPrompt(): string
    {
        return <<<'PROMPT'
Kamu adalah AI yang menganalisis screenshot dari website **monotaro.id** (Monotaro Indonesia).

Ciri khas layout Monotaro:
- Header ada logo "monotaro.id"
- Ada section "Review Pesanan" dengan tabel produk (Produk | Jumlah | Waktu persiapan barang | Total Harga (Sebelum PPN))
- Ada bagian "Rangkuman Pesanan" (kanan): Subtotal Sebelum PPN, Biaya Pengiriman, PPN
- Ada "Total Pesanan" dalam huruf besar
- Metode pembayaran misalnya "BCA Virtual Account"
- Ada nomor PO dan opsi "Butuh Faktur Pajak?"

Ekstrak data berikut dari screenshot monotaro.id:

═══ DATA VENDOR ═══
- vendor_name: default "Monotaro" (atau nama toko kalau ada)
- marketplace: "Monotaro"
- company_name: "PT Monotaro Indonesia" (kalau terlihat)
- store_url: URL Monotaro kalau terlihat

═══ RINCIAN BIAYA (angka saja, tanpa titik/koma) ═══
- subtotal: "Subtotal Sebelum PPN"
- shipping_cost: "Biaya Pengiriman"
- discount_voucher: diskon kalau ada (default 0)
- tax_ppn: "PPN" (biasanya 11% atau 12%)
- total_before_tax: subtotal + shipping - diskon
- total_price: "Total Pesanan" (angka besar di kanan bawah)
- tax_note: "Exclude Tax" (karena Monotaro biasa exclude PPN)

═══ METODE PEMBAYARAN ═══
- payment_method: "Virtual Account" / "Transfer Bank" / "COD"
- payment_bank: mis. "BCA Virtual Account", "Mandiri", "BNI"

═══ PENGIRIMAN & REPUTASI ═══
- estimated_delivery: gabungan dari "Waktu persiapan barang" + kurir, mis. "4-5 Sep"
- rating_star: rating bintang (0.0 - 5.0) jika terlihat (default 0)
- review_count: jumlah penilaian/ulasan jika terlihat (mis. "1,9RB" atau 1900, default 0)
- sold_count: jumlah terjual jika terlihat (mis. "4RB+" atau 4000, default 0)

═══ DETAIL PRODUK (items array) ═══
Untuk setiap baris di tabel "Review Pesanan":
- product_name: nama produk (mis. "Kantong Plastik...")
- variant: "-"
- sku: "No. SKU: S034771419" → isi "S034771419"
- quantity: kolom "Jumlah"
- unit_price: harga satuan (dari "Rp28.900")
- subtotal: quantity × unit_price
- stock_status: "Ready Stock" / dll
- weight: angka desimal saja tanpa satuan "kg" (mis. dari "Berat = 0.83 kg" → 0.83, default null)

═══ CATATAN ═══
- notes: info penting (nomor PO, promo, dll)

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
      "payment_method": "Virtual Account",
      "payment_bank": "BCA Virtual Account",
      "estimated_delivery": "...",
      "rating_star": 0,
      "review_count": 0,
      "sold_count": 0,
      "notes": "...",
      "items": [
        {
          "product_name": "...",
          "variant": null,
          "sku": "...",
          "quantity": 1,
          "unit_price": 0,
          "subtotal": 0,
          "stock_status": "Ready Stock",
          "weight": null
        }
      ]
    }
  ]
}

ATURAN:
1. Semua harga HARUS angka bulat (integer), tanpa titik/koma/Rp.
2. Prioritas angka "Total Pesanan" sebagai total_price.
3. Berat (weight) HARUS angka saja tanpa "kg".
4. Kalau beberapa screenshot, GABUNG jadi 1 vendor Monotaro (merge items).
5. Jangan tambahkan apapun di luar JSON.
PROMPT;
    }

    private function buildOthersPrompt(): string
    {
        return <<<'PROMPT'
Kamu adalah AI yang menganalisis screenshot dari marketplace Indonesia **SELAIN Monotaro**.

Marketplace yang didukung: **Shopee, Tokopedia, Lazada, Bukalapak, Blibli, dan lainnya**.

Ciri khas tiap marketplace:
- **Shopee**: warna orange, "Total Pesanan", "Voucher Toko", "Opsi Pengiriman", kurir (Reguler, Hemat Kargo), serta di halaman produk ada rating bintang (mis. "5.0 ★★★★★"), jumlah penilaian (mis. "1,9RB Penilaian"), dan jumlah terjual (mis. "4RB+ Terjual")
- **Tokopedia**: warna hijau, "Total Bayar", "Asuransi Pengiriman", rating bintang, terjual, ulasan
- **Lazada**: warna biru-ungu, "Total Pembayaran", rating & terjual
- **Bukalapak**: merah, "Total Harga"
- **Blibli**: biru, "Total Pembayaran"

Ekstrak data berikut:

═══ DATA VENDOR ═══
- vendor_name: nama toko/vendor (mis. "Pusat Grosir ATK Murah Bdg" atau "Shopee")
- marketplace: platformnya ("Shopee" / "Tokopedia" / "Lazada" / "Bukalapak" / "Blibli")
- company_name: nama PT/CV kalau terlihat
- store_url: URL toko kalau terlihat

═══ RINCIAN BIAYA (angka saja, tanpa titik/koma) ═══
- subtotal: total harga produk sebelum ongkir
- shipping_cost: "Ongkir" / "Biaya Pengiriman" / "Opsi Pengiriman"
- discount_voucher: "Voucher Toko" / "Diskon" / "Kupon" (angka positif)
- tax_ppn: "PPN" kalau ada
- total_before_tax: subtotal + ongkir - diskon
- total_price: "Total Pesanan" / "Total Bayar" / "Total Pembayaran"
- tax_note: "Include Tax" atau "Exclude Tax"

═══ METODE PEMBAYARAN ═══
- payment_method: "Transfer Bank" / "COD" / "QRIS" / "Virtual Account"
- payment_bank: nama bank kalau ada (BCA, Mandiri, BNI, dll)

═══ PENGIRIMAN & REPUTASI PRODUK/TOKO ═══
- estimated_delivery: mis. "4-5 Sep dengan Reguler" atau "2 - 3 Des"
- rating_star: angka rating bintang (0.0 - 5.0), mis. dari "5.0 ★★★★★" → 5.0
- review_count: jumlah penilaian/ulasan, mis. dari "1,9RB Penilaian" → "1,9RB" atau 1900
- sold_count: jumlah terjual, mis. dari "4RB+ Terjual" → "4RB+" atau 4000

═══ DETAIL PRODUK (items array) ═══
Untuk setiap produk:
- product_name: nama produk lengkap
- variant: "Variasi: Spiderman" → isi "Spiderman"
- sku: nomor SKU kalau ada
- quantity: jumlah
- unit_price: harga satuan
- subtotal: quantity × unit_price
- stock_status: "Ready Stock" / "Habis"
- weight: angka desimal saja tanpa satuan "kg" (mis. 11.62, default null)
- rating_star: angka rating bintang produk jika terlihat (0.0 - 5.0)
- review_count: jumlah penilaian produk jika terlihat (mis. "1,9RB")
- sold_count: jumlah terjual produk jika terlihat (mis. "4RB+")

═══ CATATAN ═══
- notes: info penting

Balas HANYA dengan JSON MURNI (tanpa markdown):
{
  "vendors": [
    {
      "vendor_name": "...",
      "marketplace": "...",
      "company_name": "...",
      "store_url": "...",
      "subtotal": 0,
      "shipping_cost": 0,
      "discount_voucher": 0,
      "tax_ppn": 0,
      "total_before_tax": 0,
      "total_price": 0,
      "tax_note": "Include Tax",
      "payment_method": "...",
      "payment_bank": "...",
      "estimated_delivery": "...",
      "rating_star": 0,
      "review_count": 0,
      "sold_count": 0,
      "notes": "...",
      "items": [
        {
          "product_name": "...",
          "variant": "...",
          "sku": "...",
          "quantity": 1,
          "unit_price": 0,
          "subtotal": 0,
          "stock_status": "...",
          "weight": null,
          "rating_star": 0,
          "review_count": 0,
          "sold_count": 0
        }
      ]
    }
  ]
}

ATURAN PENTING:
1. Semua harga HARUS angka bulat (integer), tanpa titik/koma/Rp.
2. Ambil rating_star, review_count, dan sold_count jika terlihat di halaman produk/toko.
3. Berat (weight) HARUS angka saja tanpa "kg".
4. Kalau ada beberapa screenshot dari vendor SAMA, GABUNG jadi 1 vendor.
5. Kalau beda vendor, hasilkan multiple entries.
6. Field yang tidak terlihat: null atau 0.
7. Jangan tambahkan apapun di luar JSON.
PROMPT;
    }

    private function buildGenericPrompt(): string
    {
        return <<<'PROMPT'
Kamu adalah AI yang menganalisis screenshot dari marketplace Indonesia.

Untuk SETIAP screenshot, ekstrak:
- vendor_name, marketplace, company_name, store_url
- subtotal, shipping_cost, discount_voucher, tax_ppn, total_before_tax, total_price, tax_note
- payment_method, payment_bank, estimated_delivery, rating_star, review_count, sold_count, notes
- items (array): product_name, variant, sku, quantity, unit_price, subtotal, stock_status, weight, rating_star, review_count, sold_count

Balas HANYA dengan JSON MURNI:
{
  "vendors": [
    {
      "vendor_name": "...",
      "marketplace": "...",
      "total_price": 0,
      "tax_note": "Include Tax",
      "estimated_delivery": null,
      "rating_star": 0,
      "review_count": 0,
      "sold_count": 0,
      "items": [
        {
          "product_name": "...",
          "quantity": 1,
          "unit_price": 0,
          "subtotal": 0,
          "weight": null,
          "rating_star": 0,
          "review_count": 0,
          "sold_count": 0
        }
      ]
    }
  ]
}

ATURAN: harga angka bulat, weight angka tanpa "kg", ambil rating_star/review_count/sold_count jika terlihat, gabung vendor sama, jangan tambahkan apapun di luar JSON.
PROMPT;
    }
}