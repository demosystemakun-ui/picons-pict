<?php

namespace App\Providers;

use App\Models\CashAdvance;
use App\Models\ConsumableRequest;
use App\Models\Liquidation;
use App\Models\ProcurementComparison;
use App\Models\ProcurementRequest;
use App\Models\Reimbursement;
use App\Observers\SubmissionObserver;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (
            $this->app->environment('production')
            || request()->header('X-Forwarded-Proto') === 'https'
            || str_contains(request()->header('Host') ?? '', 'ngrok')
        ) {
            URL::forceScheme('https');
        }

        $this->syncPrNumbers();
        $this->registerSubmissionNotifications();
    }

    /** Send a notification when a submission is created or its status changes. */
    private function registerSubmissionNotifications(): void
    {
        $models = [
            ConsumableRequest::class,
            ProcurementRequest::class,
            CashAdvance::class,
            Liquidation::class,
            Reimbursement::class,
        ];

        foreach ($models as $model) {
            if (class_exists($model)) {
                $model::observe(SubmissionObserver::class);
            }
        }
    }

    /** PR 1 and PR 2 always share one number. */
    private function syncPrNumbers(): void
    {
        $isDraft = fn ($no) => trim((string) $no) === ''
            || str_starts_with(strtoupper(trim((string) $no)), 'DRAFT-');

        ProcurementRequest::saved(function ($pr) use ($isDraft) {
            if (!$pr->wasChanged('no')) {
                return;
            }

            $query = ProcurementComparison::where('procurement_request_id', $pr->id);
            (clone $query)->update(['final_number' => $pr->no]);

            [$from, $to] = $isDraft($pr->no) ? ['ready_to_print', 'draft'] : ['draft', 'ready_to_print'];
            (clone $query)->where('status', $from)->update(['status' => $to]);

            // Offline purchases are reviewed once: assigning the number completes the review
            if (!$isDraft($pr->no) && $pr->purchase_channel === 'offline' && $pr->status === 'pending') {
                $pr->update(['status' => 'ready_to_print']);
            }
        });

        ProcurementComparison::saving(function ($comparison) use ($isDraft) {
            $pr = ProcurementRequest::find($comparison->procurement_request_id);
            if (!$pr) {
                return;
            }

            $comparison->final_number = $pr->no;

            if ($isDraft($pr->no) && $comparison->status === 'ready_to_print') {
                $comparison->status = 'draft';
            }
            if (!$isDraft($pr->no) && $comparison->status === 'draft') {
                $comparison->status = 'ready_to_print';
            }
        });
    }
}