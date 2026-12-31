<?php

$file = __DIR__ . '/resources/views/procurement/print-final.blade.php';
$code = file_get_contents($file);
if ($code === false) exit("File tidak ditemukan: {$file}\n");

$patches = [];

// 1) Nomor PR 1 mengikuti nomor PR 2
$patches['nomor PR 1'] = ['~\$pr1\s*=\s*\$pr1 \?\? \(\$p\[\'pr1\'\] \?\? null\);~', <<<'BLADE'
$pr1            = $pr1 ?? ($p['pr1'] ?? null);
    if (is_array($pr1)) {
        $pr1['no'] = $p['no'] ?? ($pr1['no'] ?? '');
    }
BLADE];

// 2) Resolver gambar anti 404
$patches['resolver gambar'] = ['~[ \t]*/\*\s*\* FIX: resolve gambar.*?(?=[ \t]*\$cleanAttachmentName = )~s', <<<'BLADE'
    $resolvePrintImage = function ($att): ?string {
        $get = fn (string $key) => is_array($att) ? ($att[$key] ?? null) : ($att->{$key} ?? null);

        if ($dataUri = (string) $get('data_uri')) return $dataUri;
        if ($stream = (string) $get('stream_url')) return $stream;
        if ($get('id') && \Illuminate\Support\Facades\Route::has('procurement.attachment.stream')) {
            return route('procurement.attachment.stream', $get('id'));
        }

        foreach (['public_url', 'image_url', 'url'] as $key) {
            $url = trim((string) $get($key));
            if (preg_match('#^https?://#i', $url) && !str_contains($url, 'cloudflarestorage.com')) {
                return $url;
            }
        }

        return null;
    };


BLADE];

// 3) Satu label nomor PR
$patches['label nomor'] = ['~<strong>Final PR:</strong>.*?<strong>Initial PR:</strong>[^\r\n]*~s', <<<'BLADE'
<strong>PR No.:</strong> {{ $p['no'] ?? '-' }}
BLADE];

foreach ($patches as $name => [$pattern, $replacement]) {
    $code = preg_replace_callback($pattern, fn () => $replacement, $code, -1, $count);
    if ($count !== 1) exit("Gagal pada '{$name}' (cocok {$count}x). File tidak diubah.\n");
}

if (!copy($file, $file . '.bak')) exit("Backup gagal. File tidak diubah.\n");
file_put_contents($file, $code);
echo "Selesai. Backup: {$file}.bak\n";
