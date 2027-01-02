<?php
// Put in the project root, then run: php patch-views.php

// literal match
function L(string $s): string { return '~' . preg_quote($s, '~') . '~u'; }
// replace with fixed text
function T(string $s): Closure { return fn () => $s; }

$dir = 'resources/views/procurement/comparison/';
$online = "\$procurement->purchase_channel !== 'offline'";

$files = [
    'index.blade.php' => [
        'input permission' => ['~\$canShowInputForms = in_array\(\$statusPR1, \[.*?\], true\) && !\$isFinalApproved && !\$isRejected;~s',
            T('$canShowInputForms = \App\Http\Middleware\ComparisonAccess::canEdit(auth()->user(), $procurement) && !$isFinalApproved && !$isRejected;')],
        'hide checklist' => ['~\{\{--[^\n]*CHECKLIST TARGET BARANG PER VENDOR[^\n]*--\}\}~u',
            fn ($m) => "@if($online)\n    " . $m[0]],
        'built-in form' => ['~(\{\{--[^\n]*AI SCAN & MANUAL INPUT SECTION[^\n]*--\}\}\s*)@if\(\$canShowInputForms\)~u',
            fn ($m) => "@endif\n\n    " . $m[1] . "@if(\$canShowInputForms && $online)"],
        'offline form' => ['~\{\{--[^\n]*TABLE VENDOR[^\n]*--\}\}~u',
            fn ($m) => "@include('procurement.comparison.manual-vendor-form')\n\n    " . $m[0]],
        'header number' => ['~PR Awal: (<span.*?</span>)\s*@if\(\$procurement->finalComparison\?->final_number\).*?@endif~s',
            fn ($m) => 'PR No: ' . $m[1]],
    ],
    'global-index.blade.php' => [
        'second number field' => ['~<div>\s*<label for="fixPr2NumberInput".*?</div>\s*~s', T('')],
        'second number script' => ['~[ \t]*document\.getElementById\(\'fixPr2NumberInput\'\)\.value[^\n]*\n~', T('')],
        'number label' => [L('Nomor Fix PR 1 (PR Awal)'), T('PR Number')],
        'modal title' => [L('Masukkan Nomor Fix PR 1 &amp; PR 2'), T('Set PR Number')],
        'draft info' => [L('`${draftPr1} → ${draftPr2}`'), T('draftPr1')],
        'po info' => [L("finalNo && finalNo !== '-' ? `\${prNo} → \${finalNo}` : prNo"), T('prNo')],
        'duplicate number' => ['~\{\{ \$finalNo \}\}(?=\s*@if\(\$isDraftPr2\))~', T('PR 2')],
        'approved label' => [L("'PR Awal Approved'"), T("'PR Approved'")],
        'validated label' => [L("'PR Awal Validated'"), T("'PR Validated'")],
        'edit permission' => ['~<a href="\{\{ \$editPr2Url \}\}".*?</a>~s',
            fn ($m) => "@if(\\App\\Http\\Middleware\\ComparisonAccess::canEdit(auth()->user(), \$procurement))\n" . $m[0] . "\n@endif"],
    ],
    'create-final-pr.blade.php' => [
        'hide scan' => [L('$showScanSection = $isAdmin && !$hasWinner;'), T("\$showScanSection = \$isAdmin && !\$hasWinner && $online;")],
        'page title' => [L("'Create Final Purchase Request'"), T("'Create PR 2'")],
        'title' => [L("'Create Final PR'"), T("'Create PR 2'")],
        'heading' => ['~>Create Final PR</h1>~', T('>Create PR 2</h1>')],
        'admin note' => [L('Nomor Final PR akan diisi oleh Admin saat proses review.'), T('The PR number will be assigned by Admin during review.')],
        'send button' => ['~Save Draft(?=\s*</button>)~', T("{{ \$isAdmin ? 'Save Draft' : 'Send Draft to Admin' }}")],
    ],
];

foreach ($files as $name => $rules) {
    $path = $dir . $name;
    if (!is_file($path)) { echo "NOT FOUND: $path\n"; continue; }

    $original = file_get_contents($path);
    $code = str_replace("\r\n", "\n", $original);

    // drop a manually added include so the form is not shown twice
    $code = preg_replace("~[ \t]*@include\('procurement\.comparison\.manual-vendor-form'\)\n~", '', $code);

    $missing = [];
    foreach ($rules as $rule => [$pattern, $replace]) {
        $code = preg_replace_callback($pattern, $replace, $code, -1, $count);
        if (!$count) $missing[] = $rule;
    }

    // All or nothing per file
    if ($missing) { echo "SKIPPED $name, not matched: " . implode(', ', $missing) . "\n"; continue; }

    file_put_contents($path . '.bak', $original);
    file_put_contents($path, $code);
    echo "UPDATED: $name\n";
}