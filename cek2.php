<?php

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

foreach ([3, 90, 91, 109] as $id) {
    $s = App\Models\DepartmentStock::with('item', 'department')->find($id);

    echo $s
        ? "Baris {$id}: {$s->item?->item_code} | {$s->item?->item_name} | {$s->department?->name} | sisa {$s->stock}\n"
        : "Baris {$id}: SUDAH TIDAK ADA\n";
}