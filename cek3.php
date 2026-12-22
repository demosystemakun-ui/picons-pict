<?php

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\DepartmentStock;
use Illuminate\Http\Request;

echo "Query langsung:\n";
foreach (DepartmentStock::with('item', 'department')
    ->whereHas('item', fn ($q) => $q->where('item_name', 'like', '%lakban%'))->get() as $s) {
    echo "- id={$s->id} {$s->item->item_name} | {$s->department?->name} (dept {$s->department_id}) | stok {$s->stock}\n";
}

Illuminate\Support\Facades\Auth::login(App\Models\User::role('Super Admin')->first());

foreach ([[], ['group' => 'office']] as $extra) {
    $request = Request::create('/inventory/stock', 'GET', ['search' => 'lakban'] + $extra);
    $app->instance('request', $request);
    $view = $app->make(App\Http\Controllers\InventoryStockController::class)->index($request);
    echo "Lewat controller " . json_encode($extra) . ": " . $view->getData()['stocks']->total() . " hasil\n";
}