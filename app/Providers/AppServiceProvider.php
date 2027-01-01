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

    /** The PR 2 number is always the same as the PR 1 number. */
    private function syncPrNumbers(): void
    {
        $isDraft = fn ($no) => trim((string) $no) === ''
            || str_starts_with(strtoupper(trim((string) $no)), 'DRAFT-');

        // PR 1 number changes -> PR 2 follows
        ProcurementRequest::saved(function ($pr) use ($isDraft) {
            if (!$pr->wasChanged('no')) {
                return;
            }

            $query = ProcurementComparison::where('procurement_request_id', $pr->id);
            (clone $query)->update(['final_number' => $pr->no]);

            if (!$isDraft($pr->no)) {
                (clone $query)->where('status', 'draft')->update(['status' => 'ready_to_print']);
            }
        });

        // PR 2 is saved -> its number is always taken from PR 1
        ProcurementComparison::saving(function ($comparison) use ($isDraft) {
            $no = ProcurementRequest::whereKey($comparison->procurement_request_id)->value('no');
            if (!$no) {
                return;
            }

            $comparison->final_number = $no;

            if ($comparison->status === 'draft' && !$isDraft($no)) {
                $comparison->status = 'ready_to_print';
            }
        });
    }
}