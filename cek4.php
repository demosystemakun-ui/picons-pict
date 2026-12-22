<?php

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\URL;

foreach (['inventory.scan.dept', 'inventory.scan.item'] as $name) {
    $route = app('router')->getRoutes()->getByName($name);
    echo "{$name}: " . implode(', ', $route?->gatherMiddleware() ?? ['TIDAK ADA']) . "\n";
}

$dept = App\Models\Department::where('code', 'OFC')->first();
echo "\nURL tes: " . URL::signedRoute('inventory.scan.dept', $dept->id, null, false) . "\n";

echo "\nIsi print-qr yang membuat link:\n";
foreach (file(resource_path('views/inventory/stock/print-qr.blade.php')) as $i => $line) {
    if (preg_match('/scanUrl|route\(|qr/i', $line)) echo ($i + 1) . ': ' . trim($line) . "\n";
}
