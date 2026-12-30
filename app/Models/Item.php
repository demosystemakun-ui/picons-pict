<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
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

    public function getImageUrlAttribute(): ?string
    {
        $raw = trim((string) ($this->image ?? ''));
        if ($raw === '') {
            return null;
        }

        if (Str::startsWith($raw, ['http://', 'https://', '/'])) {
            return $raw;
        }

        $base = rtrim((string) (config('filesystems.disks.r2.url') ?: env('R2_PUBLIC_URL', '')), '/');
        if ($base !== '') {
            return $base . '/' . ltrim($raw, '/');
        }

        return Storage::disk('r2')->url($raw);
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
