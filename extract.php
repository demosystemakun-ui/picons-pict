<?php
if (($_GET['key'] ?? '') !== 'picons-extract-2312') { http_response_code(404); exit; }

$base = dirname(__DIR__);
$files = glob($base . '/_zip/*.zip');
if (!$files) { exit('SELESAI. Sekarang hapus extract.php dan folder _zip.'); }

$zip = new ZipArchive();
if ($zip->open($files[0]) !== true) { exit('Gagal membuka ' . basename($files[0])); }
if (!$zip->extractTo($base)) { exit('Gagal ekstrak ' . basename($files[0])); }
$zip->close();
unlink($files[0]);

header('Refresh: 2');
echo basename($files[0]) . ' beres, sisa ' . (count($files) - 1);