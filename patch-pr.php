<?php
// Put in the project root (D:\picons), then run: php patch-pr.php

$files = [
    'app/Http/Controllers/ProcurementRequestController.php' => [
        'validation' => ["#('create_mode' => 'nullable\|in:single,bundle',)#",
            fn ($m) => $m[1] . "\n            'purchase_channel' => 'required|in:online,offline',"],
        'save channel' => ['#\$procurementRequest = ProcurementRequest::create\(\$validated\);#',
            fn ($m) => $m[0] . "\n            \$procurementRequest->forceFill(['purchase_channel' => \$validated['purchase_channel']])->save();"],
        'bundle rule' => ['#\$isBundle = \(\$request->input.*?;#',
            fn () => "\$isBundle = \$validated['purchase_channel'] === 'offline';"],
        'print number' => ["#\\\$procurement\['no'\]\s*=\s*ltrim\(\(string\) \(\\\$final\?->final_number.*?;\s*\\\$procurement\['pr_awal_no'\]\s*=.*?;#",
            fn () => "\$procurement['no'] = \$procurement['pr_awal_no'] = ltrim((string) \$procurementRequest->no, '/');"],
        'final number' => ["#\\\$procurement\['final_number'\]\s*=\s*\\\$final\?->final_number \?\? '';#",
            fn () => "\$procurement['final_number'] = \$procurementRequest->no;"],
    ],
    'resources/views/procurement/create.blade.php' => [
        'purchase source' => ['#[ \t]*\{\{-- Order Type \+ Procurement Method --\}\}#', fn ($m) => <<<'BLADE'
                <div>
                    <span class="{{ $label }}">Purchase Source <span class="text-red-500">*</span></span>
                    @foreach(['online' => 'Online Marketplace', 'offline' => 'Offline Store / Company'] as $v => $t)
                        <label class="inline-flex items-center gap-1.5 mr-4 text-xs text-gray-700 dark:text-gray-300">
                            <input type="radio" name="purchase_channel" value="{{ $v }}" @checked(old('purchase_channel', 'online') === $v)> {{ $t }}
                        </label>
                    @endforeach
                </div>


BLADE . $m[0]],
        'empty div' => ['#\n[ \t]*<div>\s*</div>(?=\s*<div class="col-span-4 sm:col-span-1">)#', fn () => ''],
        'vendor suggestion' => ['#([ \t]*\{\{-- VENDOR SUGGESTION --\}\}.*?</p>\s*</div>\n)(.*?@endforeach\s*</div>\n)#s',
            fn ($m) => $m[2] . $m[1]],
        'submit button' => ['#<button type="submit" name="create_mode" value="single".*?value="bundle".*?</button>#s',
            fn () => '<button type="submit" class="h-9 px-4 rounded-md bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold">Submit PR</button>'],
        'consumable signers' => ["#\['HRGA', 'PIC', 'Ops Manager'\]#", fn () => "['PIC', 'Ops Manager', 'COO', 'HRGA']"],
        'manual signers' => ["#\['PIC', 'Ops Manager', 'FEM Manager', 'COO'\]#", fn () => "['PIC', 'Ops Manager', 'COO']"],
        'preset label' => ['#Manual \(PIC, Ops, FEM, COO\)#', fn () => 'Manual (PIC, Ops, COO)'],
    ],
];

foreach ($files as $path => $rules) {
    if (!is_file($path)) { echo "NOT FOUND: $path\n"; continue; }

    $original = file_get_contents($path);
    $code = str_replace("\r\n", "\n", $original);
    $missing = [];

    foreach ($rules as $name => [$pattern, $replace]) {
        $code = preg_replace_callback($pattern, $replace, $code, -1, $count);
        if (!$count) $missing[] = $name;
    }

    // All or nothing per file
    if ($missing) { echo "SKIPPED $path, not matched: " . implode(', ', $missing) . "\n"; continue; }

    file_put_contents($path . '.bak', $original);
    file_put_contents($path, $code);
    echo "UPDATED: $path\n";
}