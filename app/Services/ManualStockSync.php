<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentStock;
use App\Models\Item;
use App\Models\ManualConsumableSummary;
use App\Models\StockIn;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualStockSync
{
    /** Divisi di rekap => kode departemen di inventory. */
    private const DIVISION_CODES = [
        'office'        => 'OFC',
        'domestic'      => 'DOM',
        'exim'          => 'EXP',
        'international' => 'EXP',
    ];

    /** Samakan stok dengan isi rekap. Aman dipanggil berkali-kali (tidak dobel). */
    public static function sync(ManualConsumableSummary $summary): void
    {
        DB::transaction(function () use ($summary) {
            $target = []; // department_stock_id => qty

            if ($summary->delivery_date) {
                $departmentId = self::departmentId((string) $summary->division);

                foreach ($summary->items()->get() as $row) {
                    $item  = self::findOrCreateItem((string) $row->item_name, (string) $row->unit);
                    $stock = DepartmentStock::firstOrCreate(
                        ['department_id' => $departmentId, 'item_id' => $item->id],
                        ['stock' => 0]
                    );

                    $target[$stock->id] = ($target[$stock->id] ?? 0) + (int) round((float) $row->qty);
                }
            }

            self::apply($summary, $target);
        });
    }

    /** Tarik kembali stok dari rekap yang dihapus. */
    public static function remove(ManualConsumableSummary $summary): void
    {
        DB::transaction(fn () => self::apply($summary, []));
    }

    private static function apply(ManualConsumableSummary $summary, array $target): void
    {
        $tag     = "[MCS#{$summary->id}]";
        $history = StockIn::where('note', 'like', $tag . '%');
        $old     = (clone $history)->get()
            ->groupBy('department_stock_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity_in'));

        $ids = array_unique(array_merge(array_keys($target), $old->keys()->all()));

        foreach ($ids as $id) {
            $stock = DepartmentStock::with('item')->lockForUpdate()->find($id);
            if (! $stock) {
                continue;
            }

            $new = (int) $stock->stock - (int) $old->get($id, 0) + ($target[$id] ?? 0);

            if ($new < 0) {
                throw ValidationException::withMessages([
                    'items' => "Stok {$stock->item?->item_name} sudah terpakai, jadi tidak bisa dikurangi sebanyak itu.",
                ]);
            }

            $stock->stock = $new;
            $stock->save();
        }

        $history->delete();

        foreach ($target as $id => $qty) {
            (new StockIn())->forceFill([
                'department_stock_id' => $id,
                'user_id'             => auth()->id(),
                'quantity_in'         => $qty,
                'note'                => mb_substr("{$tag} {$summary->pr_no} | {$summary->vendor_name}", 0, 255),
                'created_at'          => $summary->delivery_date,
                'updated_at'          => now(),
            ])->save();
        }
    }

    private static function departmentId(string $division): int
    {
        $key  = mb_strtolower(trim($division));
        $code = self::DIVISION_CODES[$key] ?? strtoupper($key);

        $id = Department::whereRaw('UPPER(TRIM(code)) = ?', [$code])->value('id')
            ?? Department::whereRaw('LOWER(TRIM(name)) = ?', [$key])->value('id');

        if (! $id) {
            throw ValidationException::withMessages([
                'division' => "Departemen untuk divisi \"{$division}\" tidak ditemukan.",
            ]);
        }

        return (int) $id;
    }

    private static function findOrCreateItem(string $name, string $unitName): Item
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $item = Item::whereRaw('LOWER(TRIM(item_name)) = ?', [mb_strtolower($name)])->first();

        if ($item) {
            return $item;
        }

        $next = 1;
        while (Item::where('item_code', $code = 'AUTO-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }

        return Item::create([
            'item_code'     => $code,
            'item_name'     => $name,
            'category_id'   => Category::orderBy('id')->value('id'),
            'unit_id'       => Unit::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($unitName))])->value('id')
                ?? Unit::orderBy('id')->value('id'),
            'minimum_stock' => 0,
            'current_stock' => 0,
        ]);
    }
}