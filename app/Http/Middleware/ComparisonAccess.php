<?php

namespace App\Http\Middleware;

use App\Models\ProcurementRequest;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class ComparisonAccess
{
    public static function canEdit(?User $user, ProcurementRequest $pr): bool
    {
        if (!$user) return false;

        $draft = blank($pr->no) || str_starts_with(strtoupper($pr->no), 'DRAFT-');
        $admin = $user->hasAnyRole(['Super Admin', 'Admin']);

        if ($pr->purchase_channel === 'offline') {
            return $admin || ((int) $pr->user_id === (int) $user->id && $draft);
        }

        return $admin && !$draft && !in_array($pr->status, ['pending', 'revision', 'rejected'], true);
    }

    public function handle(Request $request, Closure $next)
    {
        $pr = $request->route('procurement');

        abort_if($request->routeIs('procurement.comparisons.scan*') && $pr->purchase_channel === 'offline',
            403, 'Scanning is not available for offline purchases.');

        // Numbering and decisions are already Admin-only and must work while still draft
        $exempt = $request->routeIs('*.fix-numbers', '*.update-final-number', '*.final-pr.decision');
        $write = !$request->isMethod('get') || $request->routeIs('*.final-pr.create');

        abort_if($write && !$exempt && !self::canEdit($request->user(), $pr),
            403, 'You cannot edit PR 2 at this stage.');

        return $next($request);
    }
}