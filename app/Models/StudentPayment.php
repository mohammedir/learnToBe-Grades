<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** دفعة من ولي الأمر (سند قبض) */
class StudentPayment extends Model
{
    public const METHODS = ['cash' => 'نقداً', 'transfer' => 'تحويل بنكي', 'wallet' => 'محفظة إلكترونية', 'cheque' => 'شيك', 'other' => 'أخرى'];

    protected $fillable = ['student_id', 'amount', 'paid_at', 'method', 'payer_name', 'reference', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'paid_at' => 'date'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }

    public function getReceiptNoAttribute(): string
    {
        return 'R-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
