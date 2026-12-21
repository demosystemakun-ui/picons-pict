<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualConsumableSummaryItem extends Model
{
    protected $guarded = ['id'];

    public function summary()
    {
        return $this->belongsTo(ManualConsumableSummary::class, 'manual_consumable_summary_id');
    }
}
