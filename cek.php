<?php

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\DepartmentStock;
use App\Models\Item;
use App\Models\StockUsage;

$item = Item::where('item_code', 'ITM-OLD-072')->first();

echo "== BARIS STOK BANTEX ==\n";
foreach (DepartmentStock::where('item_id', $item?->id)->get() as $s) {
    echo "id={$s->id} dept={$s->department_id} stok={$s->stock} update={$s->updated_at}\n";
}

echo "\n== 10 PEMAKAIAN TERAKHIR ==\n";
foreach (StockUsage::latest('id')->take(10)->get() as $u) {
    echo json_encode($u->getAttributes()) . "\n";
}

echo "\nTotal pemakaian: " . StockUsage::count() . " | ID terbesar: " . StockUsage::max('id') . "\n";