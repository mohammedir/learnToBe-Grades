<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// حذف سجل الحركات الأقدم من أسبوع (يحدث تلقائياً أيضاً مرة يومياً دون الحاجة لـ cron)
Artisan::command('school:prune-logs', function () {
    $n = \App\Support\ActivityLogger::prune(true);
    $this->info("حُذف {$n} سجل أقدم من ".\App\Models\ActivityLog::KEEP_DAYS.' أيام.');
})->purpose('حذف سجل الحركات الأقدم من أسبوع');

\Illuminate\Support\Facades\Schedule::command('school:prune-logs')->weekly();
