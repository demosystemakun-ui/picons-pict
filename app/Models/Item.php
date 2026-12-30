<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_code',
        'item_name',
        'category_id',
        'unit_id',
        'minimum_stock',
        'current_stock',
        'description',
        'image',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'minimum_stock' => 'integer',
            'current_stock' => 'integer',
        ];
    }

    /** Path file di bucket R2, atau null kalau gambarnya link luar / kosong. */
    public function imagePath(): ?string
    {
        $raw    = trim((string) $this->image);
        $prefix = 'attachments/consumable-items/';

        if ($raw === '') {
            return null;
        }

        if (Str::startsWith($raw, ['http://', 'https://'])) {
            // Link endpoint R2 bersifat privat, jadi ambil path file-nya saja
            $host = (string) parse_url($raw, PHP_URL_HOST);

            if (! str_ends_with($host, 'r2.cloudflarestorage.com') || ! str_contains($raw, $prefix)) {
                return null;
            }

            return $prefix . strtok(Str::after($raw, $prefix), '?');
        }

        return ltrim($raw, '/');
    }

    public function getImageUrlAttribute(): ?string
    {
        $raw = trim((string) $this->image);

        if ($raw === '') {
            return null;
        }

        $path = $this->imagePath();

        // Link luar dipakai apa adanya
        if ($path === null) {
            return $raw;
        }

        // Parameter v berubah saat gambar diganti, supaya cache browser ikut diperbarui
        return route('items.image', ['item' => $this->id, 'v' => substr(md5($path), 0, 8)]);
    }

    public function departmentStocks()
    {
        return $this->hasMany(DepartmentStock::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function isLowStock(): bool
    {
        return $this->current_stock <= $this->minimum_stock;
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('current_stock', '<=', 'minimum_stock');
    }
}