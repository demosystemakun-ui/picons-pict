<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProcurementRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_RECEIVED  = 'received';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REVISION  = 'revision';
    public const STATUS_REJECTED  = 'rejected';

    protected $fillable = [
        'no',
        'date',
        'department_id',
        'request_by',
        'division',
        'prepared_by',
        'description',
        'source',

        'is_new_order',
        'is_repeat_order',
        'is_goods',
        'is_services',

        'background',
        'purpose',
        'required_spec',
        'vendor_suggestion',

        'item_name',
        'item_requirement_note',
        'quantity',
        'target_purchase',

        // Slot penandatangan (nama & role custom untuk cetak fisik, tanpa validasi TTD di sistem)
        'pic_name',
        'ops_manager_name',
        'fem_manager_name',
        'coo_name',
        'custom_signatures',

        'status',
        'procurement_method',
        'budget_type',
        'review_notes',
        'user_id',
    ];

    protected $casts = [
        'date'              => 'datetime',
        'request_date'      => 'date',
        'is_new_order'      => 'boolean',
        'is_repeat_order'   => 'boolean',
        'is_goods'          => 'boolean',
        'is_services'       => 'boolean',
        'custom_signatures' => 'array',
    ];

    /* ═══════════════════════════════════════════════════════════════
       RELATIONS
    ═══════════════════════════════════════════════════════════════ */

    public function items()
    {
        return $this->hasMany(ProcurementRequestItem::class);
    }

    public function attachments()
    {
        return $this->hasMany(ProcurementComparisonAttachment::class)->orderBy('sort_order');
    }

    public function vendors()
    {
        return $this->hasMany(ProcurementVendor::class)->orderBy('total_price');
    }

    public function winnerVendor()
    {
        return $this->hasOne(ProcurementVendor::class)->where('is_winner', true);
    }

    public function finalComparison()
    {
        return $this->hasOne(ProcurementComparison::class)
            ->whereNotNull('final_number')
            ->orderByDesc('is_selected')
            ->orderByDesc('id');
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class, 'procurement_request_id');
    }

    public function purchase()
    {
        return $this->hasOne(Purchase::class, 'procurement_request_id')->latestOfMany('id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function documents()
    {
        return $this->morphMany(DocumentArchive::class, 'documentable');
    }

    /* ═══════════════════════════════════════════════════════════════
       BOOT
    ═══════════════════════════════════════════════════════════════ */
    protected static function booted()
    {
        static::saving(function ($model) {
            $activeType = collect([
                'is_new_order'    => $model->is_new_order,
                'is_repeat_order' => $model->is_repeat_order,
                'is_goods'        => $model->is_goods,
                'is_services'     => $model->is_services,
            ])->search(fn ($value) => $value === true || $value === 1 || $value === '1');

            $model->is_new_order    = false;
            $model->is_repeat_order = false;
            $model->is_goods        = false;
            $model->is_services     = false;

            if ($activeType) {
                $model->{$activeType} = true;
            }
        });
    }

    /* ═══════════════════════════════════════════════════════════════
       HELPERS
    ═══════════════════════════════════════════════════════════════ */

    public function isDraftNumber(): bool
    {
        $val = strtoupper(trim((string) $this->no));
        return $val === '' || str_starts_with($val, 'DRAFT-');
    }

    /**
     * Daftar penandatangan PR 1 (custom dinamis, tidak wajib PIC/Ops/FEM/COO).
     */
    public function resolvedSignatures(): array
    {
        $raw = $this->custom_signatures;

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        if (is_array($raw) && !empty($raw)) {
            return collect($raw)
                ->filter(fn ($row) => ($row['enabled'] ?? true) && trim((string) ($row['name'] ?? '')) !== '')
                ->values()
                ->map(fn ($row) => [
                    'role' => trim((string) ($row['role'] ?? 'Signer')),
                    'name' => trim((string) ($row['name'] ?? '')),
                ])
                ->all();
        }

        return collect([
            ['role' => 'PIC',         'name' => $this->pic_name],
            ['role' => 'Ops Manager', 'name' => $this->ops_manager_name],
            ['role' => 'FEM Manager', 'name' => $this->fem_manager_name],
            ['role' => 'COO',         'name' => $this->coo_name],
        ])
            ->filter(fn ($row) => trim((string) ($row['name'] ?? '')) !== '')
            ->values()
            ->all();
    }

    public static function generateNumber(string $division = 'OPS', string $prefix = 'PICT'): string
    {
        $romans = [
            1  => 'I',   2  => 'II',  3  => 'III', 4  => 'IV',
            5  => 'V',   6  => 'VI',  7  => 'VII', 8  => 'VIII',
            9  => 'IX',  10 => 'X',   11 => 'XI',  12 => 'XII',
        ];

        $currentMonth = (int) now()->format('n');
        $monthRoman   = $romans[$currentMonth] ?? 'I';
        $year         = now()->format('Y');

        return "/PR/{$division}/{$prefix}-{$monthRoman}-{$year}";
    }

    /* ═══════════════════════════════════════════════════════════════
       SCOPES
    ═══════════════════════════════════════════════════════════════ */

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeForDepartment($query, $departmentId)
    {
        return $query->where('department_id', $departmentId);
    }
}