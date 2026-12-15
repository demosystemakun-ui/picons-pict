<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_id',
        'code',
        'name',
        'cost_center',
        'report_group',
        'type',
        'is_admin_only',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active'     => 'boolean',
            'is_admin_only' => 'boolean',
        ];
    }

    /* ═══════════════════════════════════════════════════════════════
       HIERARCHY RELATIONS
    ═══════════════════════════════════════════════════════════════ */

    public function parent()
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    public function root()
    {
        return $this->parent_id ? $this->parent->root() : $this;
    }

    /**
     * ID induk Operations (untuk roll-up biaya/laporan).
     */
    public function getOperationDepartmentId(): int
    {
        return $this->parent_id ?? $this->id;
    }

    /* ═══════════════════════════════════════════════════════════════
       EXISTING RELATIONS
    ═══════════════════════════════════════════════════════════════ */

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function procurementRequests()
    {
        return $this->hasMany(ProcurementRequest::class);
    }

    public function inventoryStocks()
    {
        return $this->hasMany(InventoryStock::class);
    }

    public function procurementRequestItems()
    {
        return $this->hasMany(ProcurementRequestItem::class);
    }

    /* ═══════════════════════════════════════════════════════════════
       SCOPES
    ═══════════════════════════════════════════════════════════════ */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeExim($query)
    {
        return $query->where('report_group', 'EXIM');
    }

    public function scopeAdminOnly($query)
    {
        return $query->where('is_admin_only', true);
    }
}