<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مستحق على طالب (رسم) أو خصم له */
class StudentCharge extends Model
{
    protected $fillable = ['student_id', 'fee_item_id', 'plan_id', 'kind', 'description', 'amount', 'due_date', 'period_start', 'period_end', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'due_date' => 'date', 'period_start' => 'date', 'period_end' => 'date'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function feeItem(): BelongsTo { return $this->belongsTo(FeeItem::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** أثره على الرصيد: الرسم يزيد المطلوب والخصم ينقصه */
    public function signed(): float
    {
        return $this->kind === 'discount' ? -$this->amount : $this->amount;
    }
}
