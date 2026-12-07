<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** حركة واحدة على النظام (لا تُسجَّل هي نفسها في السجل) */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const KEEP_DAYS = 7;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public const ACTIONS = [
        'created' => ['إضافة', 'done'],
        'updated' => ['تعديل', 'part'],
        'deleted' => ['حذف', 'off'],
        'login' => ['دخول', 'info'],
        'logout' => ['خروج', 'none'],
        'failed' => ['دخول فاشل', 'off'],
        'export' => ['تصدير/طباعة', 'none'],
    ];
}
