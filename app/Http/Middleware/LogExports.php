<?php

namespace App\Http\Middleware;

use App\Support\ActivityLogger;
use Closure;
use Illuminate\Http\Request;

/** يسجّل في سجل الحركات تنزيل ملفات Excel والطباعة (من نزّل ماذا ومتى) */
class LogExports
{
    private const LABELS = [
        'export-all' => 'تصدير درجات كل الطلاب', 'export-teacher' => 'تصدير كشوف مدرس', 'sheet.export' => 'تصدير كشف',
        'teachers.export' => 'تصدير بيانات المدرسين', 'credentials' => 'بيانات دخول الطلاب', 'statement' => 'كشف حساب المطبعة',
        'attendance.export' => 'تصدير حضور المدرسين', 'purchases.print' => 'طباعة طلب شراء', 'points.print' => 'طباعة رمز QR',
        'fees.receipt' => 'طباعة سند قبض',
        'students.grades' => 'عرض كل درجات طالب', 'fees.export' => 'تصدير أرصدة رسوم الطلاب', 'fees.student.print' => 'طباعة كشف حساب رسوم طالب',
    ];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $name = (string) $request->route()?->getName();
        if ($request->isMethod('GET') && $response->isSuccessful()
            && (preg_match('/export|print|download/', $name) || str_ends_with($name, 'students.grades') || str_ends_with($name, 'fees.receipt'))) {
            $label = collect(self::LABELS)->first(fn ($l, $k) => str_contains($name, $k)) ?? $name;
            $param = collect($request->route()->parameters())->map(fn ($v) => is_object($v) ? (method_exists($v, 'getAttribute') ? ($v->full_name ?? $v->name ?? $v->title ?? $v->getKey()) : '') : $v)->filter()->implode('، ');
            ActivityLogger::write('export', $label.($param ? ': '.$param : ''));
        }

        return $response;
    }
}
