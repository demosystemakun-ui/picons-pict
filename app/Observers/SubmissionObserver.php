<?php
// Save to: app/Observers/SubmissionObserver.php

namespace App\Observers;

use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

class SubmissionObserver
{
    // model => [label, detail route]
    private const TYPES = [
        'ConsumableRequest'  => ['Consumable request', 'consumable-requests.show'],
        'ProcurementRequest' => ['Procurement request', 'procurement.show'],
        'CashAdvance'        => ['Cash advance', 'cash-advances.show'],
        'Liquidation'        => ['Liquidation', 'liquidations.show'],
        'Reimbursement'      => ['Reimbursement', 'reimbursement.show'],
    ];

    public function created(Model $model): void
    {
        $this->safely(function () use ($model) {
            [$label, $route] = self::TYPES[class_basename($model)];

            Notification::send(
                User::role(['Super Admin', 'Admin'])->get(),
                new AppNotification(
                    "New {$label}",
                    (auth()->user()?->name ?? 'A user') . ' submitted a new ' . strtolower($label) . '.',
                    route($route, $model, false)
                )
            );
        });
    }

    public function updated(Model $model): void
    {
        if (! $model->wasChanged('status')) {
            return;
        }

        $this->safely(function () use ($model) {
            [$label, $route] = self::TYPES[class_basename($model)];
            $owner = User::find($model->user_id ?? $model->requested_by ?? $model->created_by);

            $owner?->notify(new AppNotification(
                "{$label} updated",
                'Your ' . strtolower($label) . ' status is now: ' . $model->status,
                route($route, $model, false)
            ));
        });
    }

    // A failed notification must never block the submission itself
    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}