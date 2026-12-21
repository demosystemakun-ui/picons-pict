<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualConsumableSummary extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'pr_date'          => 'date',
        'procurement_date' => 'date',
        'order_date'       => 'date',
        'delivery_date'    => 'date',
    ];

    public function items()
    {
        return $this->hasMany(ManualConsumableSummaryItem::class);
    }
}
