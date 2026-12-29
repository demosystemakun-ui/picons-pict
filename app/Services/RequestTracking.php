<?php

namespace App\Services;

use App\Models\ConsumableRequest;
use App\Models\ProcurementRequest;
use Carbon\Carbon;

class RequestTracking
{
    public const STEPS = ['Submitted', 'Converted to PR', 'Ordered', 'Ready for Pickup', 'Handed Over'];

    /** Tahap saat ini (0-4) beserta tanggal tiap tahap. */
    public static function for(ConsumableRequest $req): array
    {
        $dates = [0 => $req->created_at, 1 => $req->pr_generated_at, 2 => $req->ordered_at, 3 => $req->arrived_at, 4 => $req->handed_over_at];
        $stage = $req->status === 'converted' ? 1 : 0;

        $pr = ProcurementRequest::whereHas('items', fn ($q) => $q->whereIn('consumable_request_item_id', $req->items->pluck('id')))
            ->latest()->first();

        if ($pr) {
            $stage = 1;
            $purchase = null;
            if (method_exists($pr, 'purchase')) {
                $purchase = $pr->purchase;
            } elseif (method_exists($pr, 'purchases')) {
                $purchase = $pr->purchases->sortByDesc('id')->first();
            }

            if ($purchase) {
                $stage = 2;
                $dates[2] ??= $purchase->order_date ?? $purchase->created_at;
                $arrived = $purchase->received_date ?? $purchase->received_at
                    ?? ($purchase->status === 'completed' ? $purchase->updated_at : null);
                if ($arrived) {
                    $stage = 3;
                    $dates[3] ??= $arrived;
                }
            }

            if (in_array($pr->status, ['received', 'completed'], true)) {
                $stage = max($stage, 3);
            }
        }

        // Tanda manual dari admin
        foreach ([2 => $req->ordered_at, 3 => $req->arrived_at, 4 => $req->handed_over_at] as $step => $value) {
            if ($value) {
                $stage = max($stage, $step);
            }
        }

        return [
            'stage' => $stage,
            'label' => self::STEPS[$stage],
            'dates' => array_map(fn ($d) => $d ? Carbon::parse($d)->format('d M Y') : null, $dates),
        ];
    }
}