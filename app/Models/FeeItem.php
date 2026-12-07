<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بند رسوم (رسوم دراسية، مواصلات…) لصف معيّن أو لكل المدرسة */
class FeeItem extends Model
{
    protected $fillable = ['name', 'grade_level_id', 'amount', 'due_date', 'is_active'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'due_date' => 'date', 'is_active' => 'boolean'];
    }

    public function gradeLevel(): BelongsTo { return $this->belongsTo(GradeLevel::class); }
    public function charges(): HasMany { return $this->hasMany(StudentCharge::class); }

    public function getScopeLabelAttribute(): string
    {
        return $this->gradeLevel?->name ?? 'كل الصفوف';
    }
}
