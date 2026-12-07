<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بند رسوم (رسوم دراسية، مواصلات…) لصف معيّن أو لكل المدرسة */
class FeeItem extends Model
{
    protected $fillable = ['name', 'grade_level_id', 'amount', 'frequency', 'start_month', 'end_month', 'due_date', 'is_active'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'due_date' => 'date', 'start_month' => 'date', 'end_month' => 'date', 'is_active' => 'boolean'];
    }

    public function gradeLevel(): BelongsTo { return $this->belongsTo(GradeLevel::class); }
    public function charges(): HasMany { return $this->hasMany(StudentCharge::class); }
    public function plans(): HasMany { return $this->hasMany(StudentFeePlan::class); }

    public function isMonthly(): bool
    {
        return $this->frequency === 'monthly';
    }

    /** مثل: شهرياً من 9/2026 إلى 6/2027 (10 أشهر) */
    public function getPeriodLabelAttribute(): string
    {
        if (! $this->isMonthly()) {
            return 'مرة واحدة';
        }
        $n = $this->start_month && $this->end_month ? $this->start_month->diffInMonths($this->end_month->copy()->endOfMonth()) + 1 : null;

        return 'شهرياً من '.$this->start_month?->format('n/Y').' إلى '.$this->end_month?->format('n/Y').($n ? ' ('.(int) $n.' أشهر)' : '');
    }

    public function getScopeLabelAttribute(): string
    {
        return $this->gradeLevel?->name ?? 'كل الصفوف';
    }
}
