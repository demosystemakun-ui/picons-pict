<?php
/**
 * Samakan data lama. Jalankan dari root Laravel.
 *   php sync_nomor_pr.php           -> hanya menampilkan rencana
 *   php sync_nomor_pr.php --apply   -> menyimpan perubahan
 */
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ProcurementComparison;
use App\Models\ProcurementRequest;
use Illuminate\Support\Facades\DB;

$apply = in_array('--apply', $argv, true);
$isDraft = fn ($no) => trim((string) $no) === '' || str_starts_with(strtoupper(trim((string) $no)), 'DRAFT-');

DB::transaction(function () use ($apply, $isDraft) {
    foreach (ProcurementRequest::orderBy('id')->get() as $pr) {
        $query = ProcurementComparison::where('procurement_request_id', $pr->id);
        if (!(clone $query)->exists()) continue;

        $final = (clone $query)->orderByDesc('is_selected')->orderByDesc('id')->value('final_number');
        // Nomor PR 1 dipakai, kecuali PR 1 masih draft tetapi PR 2 sudah resmi.
        $number = ($isDraft($pr->no) && !$isDraft($final)) ? $final : $pr->no;

        if ($pr->no === $number && $final === $number) continue;

        echo "PR #{$pr->id}: {$pr->no} | {$final}  =>  {$number}\n";

        if ($apply) {
            if ($pr->no !== $number) $pr->update(['no' => $number]);
            (clone $query)->update(['final_number' => $number]);
        }
    }
});

echo $apply ? "Data sudah disamakan.\n" : "Belum disimpan. Tambahkan --apply untuk menyimpan.\n";
