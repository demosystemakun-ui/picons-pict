<?php
// Jalankan dari folder project: php perbaiki-stok.php
function ubah(string $file, array $aturan): void
{
    if (! is_file($file)) {
        echo "TIDAK DITEMUKAN: $file\n";
        return;
    }
    $isi = $asli = file_get_contents($file);
    foreach ($aturan as $nama => [$pola, $ganti, $tanda]) {
        if (str_contains($isi, $tanda)) {
            echo "Sudah diperbaiki: $nama\n";
            continue;
        }
        $isi = preg_replace_callback($pola, $ganti, $isi, 1, $n);
        echo ($n ? 'OK: ' : 'GAGAL (ubah manual): ') . "$nama\n";
    }
    if ($isi !== $asli) {
        copy($file, $file . '.bak');
        file_put_contents($file, $isi);
    }
}

ubah(__DIR__ . '/app/Http/Controllers/InventoryStockController.php', [
    'dropdown barang' => [
        '/Item::whereHas\(\'departmentStocks\',\s*fn\s*\(\$q\)\s*=>\s*\$q->where\(\'department_id\',\s*\$departmentId\)\)/',
        fn () => "Item::when(! \$request->boolean('all'), fn (\$q) => \$q->whereHas(\n                'departmentStocks', fn (\$s) => \$s->where('department_id', \$departmentId)\n            ))",
        "boolean('all')",
    ],
]);

ubah(__DIR__ . '/resources/views/inventory/stock/create.blade.php', [
    'muat semua barang' => [
        '/\?department_id=\$\{departmentId\}`/',
        fn () => '?department_id=${departmentId}&all=1`',
        '&all=1',
    ],
    'jumlah stok minimal 1' => [
        '/step="0\.01" min="0" id="stock"/',
        fn () => 'step="1" min="1" id="stock"',
        'step="1" min="1" id="stock"',
    ],
    'nilai awal stok' => [
        '/old\(\'stock\', 0\)/',
        fn () => "old('stock')",
        "old('stock')",
    ],
]);