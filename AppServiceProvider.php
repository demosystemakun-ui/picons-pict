<?php

namespace App\Providers;

use App\Models\ProcurementComparison;
use App\Models\ProcurementRequest;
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
    }

    /** Nomor PR 2 selalu sama dengan nomor PR 1. */
    private function syncPrNumbers(): void
    {
        $isDraft = fn ($no) => trim((string) $no) === ''
            || str_starts_with(strtoupper(trim((string) $no)), 'DRAFT-');

        // Nomor PR 1 berubah -> PR 2 ikut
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

        // PR 2 disimpan -> nomornya selalu diambil dari PR 1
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