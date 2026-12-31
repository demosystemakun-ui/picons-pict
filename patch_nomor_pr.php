<?php
/**
 * Jalankan dari folder root Laravel:  php patch_nomor_pr.php
 * Semua perubahan diperiksa dulu. Kalau ada satu yang gagal, tidak ada file yang ditulis.
 */
$root = getcwd();
if (!is_file("$root/artisan")) exit("Jalankan dari root project Laravel (yang ada file artisan).\n");

$files = [];
$errors = [];

function load(string $path): string {
    return str_replace("\r\n", "\n", file_get_contents($path));
}

/** Ganti teks mulai $start sampai tepat sebelum $end. */
function between(string $code, string $start, string $end, string $new, string $label, array &$errors): string {
    $a = strpos($code, $start);
    $b = $a === false ? false : strpos($code, $end, $a);
    if ($a === false || $b === false) { $errors[] = $label; return $code; }
    return substr($code, 0, $a) . $new . substr($code, $b);
}

/* 1. ProcurementRequestController */
$path = "$root/app/Http/Controllers/ProcurementRequestController.php";
$code = load($path);
if (!str_contains($code, "->where('procurement_request_id', '!=', \$procurementRequest->id)->exists()")) {
    $code = preg_replace_callback(
        '/ProcurementComparison::where\(\'final_number\', \$(fullNumber|cleanValue)\)->exists\(\)/',
        fn ($m) => "ProcurementComparison::where('final_number', \${$m[1]})->where('procurement_request_id', '!=', \$procurementRequest->id)->exists()",
        $code, -1, $count
    );
    if ($count !== 2) $errors[] = "ProcurementRequestController: cek nomor (ketemu $count, harusnya 2)";
    $files[$path] = $code;
}

/* 2. VendorComparisonController */
$path = "$root/app/Http/Controllers/VendorComparisonController.php";
$code = load($path);
if (!str_contains($code, 'function applyNumber(')) {
    $store = <<<'PHP'
$inputNumber = trim((string) ($validated['final_number'] ?? ''));

            if ($isAdmin && !$this->isDraftNumber($inputNumber) && $inputNumber !== $procurement->no) {
                $used = ProcurementRequest::where('no', $inputNumber)->where('id', '!=', $procurement->id)->exists()
                    || ProcurementComparison::where('final_number', $inputNumber)
                        ->where('procurement_request_id', '!=', $procurement->id)->exists();

                if ($used) {
                    DB::rollBack();
                    return back()->withInput()->with('error', 'Nomor PR ini sudah digunakan.');
                }
                $procurement->update(['no' => $inputNumber]);
            }

            $resolvedNumber = $procurement->no;

            
PHP;
    $code = between($code, "\$inputNumber = trim((string) (\$validated['final_number']", '$fillData = [', $store, 'storeFinalPr', $errors);

    $update = <<<'PHP'
public function updateFinalNumber(Request $request, ProcurementRequest $procurement)
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'Admin']), 403);
        $request->validate(['no_prefix' => 'required|string']);

        $prefix = trim((string) $request->input('no_prefix'));
        $suffix = trim((string) $request->input('no_suffix'));
        $number = $suffix === '' ? $this->buildFullNumber($prefix, $procurement) : $prefix . '/PR/' . $suffix;

        return $this->applyNumber($procurement, $number);
    }

    
PHP;
    $code = between($code, 'public function updateFinalNumber(', 'public function approveFinalFormat(', $update, 'updateFinalNumber', $errors);

    $fix = <<<'PHP'
public function setFixNumbers(Request $request, ProcurementRequest $procurement)
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'Admin']), 403);

        $input = trim((string) ($request->input('pr1_number') ?: $request->input('final_number')));
        if ($this->isDraftNumber($input)) {
            return back()->with('error', 'Isi nomor resmi (bukan DRAFT-).');
        }

        return $this->applyNumber($procurement, $this->buildFullNumber($input, $procurement));
    }

    private function applyNumber(ProcurementRequest $procurement, string $number)
    {
        $used = ProcurementRequest::where('no', $number)->where('id', '!=', $procurement->id)->exists()
            || ProcurementComparison::where('final_number', $number)
                ->where('procurement_request_id', '!=', $procurement->id)->exists();

        if ($used) {
            return back()->with('error', 'Nomor PR ini sudah digunakan.');
        }

        $procurement->update([
            'no'     => $number,
            'status' => $procurement->status === 'approved' ? 'ready_to_print' : $procurement->status,
        ]);

        return back()
            ->with('success', "Nomor PR 1 & PR 2: {$number}")
            ->with('highlight_procurement_id', $procurement->id);
    }

    
PHP;
    $code = between($code, 'public function setFixNumbers(', 'public function scanShopee(', $fix, 'setFixNumbers', $errors);
    $files[$path] = $code;
}

/* 3. View */
$foundFinal = $foundIndex = false;
$views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/resources/views/procurement", FilesystemIterator::SKIP_DOTS));
foreach ($views as $file) {
    if (!str_ends_with($file->getFilename(), '.blade.php')) continue;
    $path = $file->getPathname();
    $code = load($path);

    if (str_contains($code, 'id="finalPrForm"')) {
        $foundFinal = true;
        if (str_contains($code, "\$defaultFinalNumber = old('final_number', \$procurement->no);")) continue;

        $suffix = <<<'PHP'
$fallbackSuffix = preg_match('/^[0-9]+\/PR\/(.+)$/', $rawPrNo, $mPr)
        ? $mPr[1]
        : 'OPS/PICT-' . ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'][now()->month - 1] . '-' . now()->year;

    
PHP;
        $code = between($code, '$fallbackSuffix = preg_match', '$existingFinalNo =', $suffix, "$path: fallbackSuffix", $errors);
        $code = between($code, '$existingFinalNo =', '$defaultPrefix =', "\$defaultFinalNumber = old('final_number', \$procurement->no);\n\n    ", "$path: defaultFinalNumber", $errors);
        $code = str_replace(['PR Awal:', 'Final PR Number @if'], ['No. PR:', 'PR Number @if'], $code);
        $files[$path] = $code;
    } elseif (str_contains($code, 'Initial PR: {{ $r->no }}')) {
        $foundIndex = true;
        $code = preg_replace_callback(
            '/<div class="font-medium text-gray-900 dark:text-white font-mono">\{\{ \$r->final_number \?\? \$r->no \}\}<\/div>.*?Initial PR:.*?@endif/s',
            fn () => '<div class="font-medium text-gray-900 dark:text-white font-mono">{{ $r->no }}</div>',
            $code, -1, $count
        );
        if ($count !== 1) $errors[] = "$path: blok nomor";
        $files[$path] = $code;
    }
}
if (!$foundFinal) $errors[] = 'View Create Final PR tidak ditemukan';
if (!$foundIndex) echo "Info: view daftar PR tidak perlu diubah atau tidak ditemukan.\n";

/* 4. AppServiceProvider (file lengkap ada di sebelah script ini) */
$new = __DIR__ . '/AppServiceProvider.php';
if (!is_file($new)) $errors[] = 'AppServiceProvider.php harus satu folder dengan script';
else $files["$root/app/Providers/AppServiceProvider.php"] = load($new);

if ($errors) exit("BATAL, tidak ada file yang diubah:\n- " . implode("\n- ", $errors) . "\n");

$backup = "$root/storage/backup_nomor_pr_" . date('Ymd_His');
foreach ($files as $path => $code) {
    $target = $backup . substr($path, strlen($root));
    if (!is_dir(dirname($target))) mkdir(dirname($target), 0777, true);
    copy($path, $target);
    file_put_contents($path, $code);
    echo "OK  " . substr($path, strlen($root) + 1) . "\n";
}
echo "Selesai. Backup: $backup\n";
