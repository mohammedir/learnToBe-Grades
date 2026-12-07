<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** اشتراك طالب في رسوم شهرية: يُستحق كل شهر ابتداءً من تاريخ بدايته الخاص (يوم التحاقه) */
class StudentFeePlan extends Model
{
    protected $fillable = ['student_id', 'fee_item_id', 'monthly_amount', 'start_date', 'end_date', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['monthly_amount' => 'float', 'start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function feeItem(): BelongsTo { return $this->belongsTo(FeeItem::class); }
    public function charges(): HasMany { return $this->hasMany(StudentCharge::class, 'plan_id'); }
}
