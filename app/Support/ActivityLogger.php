<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * سجل الحركات: يسجّل كل إضافة/تعديل/حذف على بيانات النظام، والدخول والخروج والتصدير،
 * مع اسم الحساب ووقت الحركة. يحذف تلقائياً ما مضى عليه أكثر من أسبوع (مرة يومياً).
 */
class ActivityLogger
{
    public static bool $enabled = true;

    /** أسماء الجداول بالعربية */
    public const MODELS = [
        'Mark' => 'درجة', 'Student' => 'طالب', 'User' => 'مستخدم', 'Section' => 'شعبة', 'GradeLevel' => 'صف',
        'Subject' => 'مادة', 'TeachingAssignment' => 'تكليف مدرس', 'AssessmentComponent' => 'عنصر درجة',
        'MarkApproval' => 'اعتماد درجات', 'Setting' => 'إعداد', 'StudentNote' => 'ملاحظة لطالب',
        'Quiz' => 'اختبار', 'QuizQuestion' => 'سؤال اختبار', 'QuizAttempt' => 'محاولة اختبار',
        'AttendancePoint' => 'رمز QR حضور', 'AttendanceRecord' => 'تسجيل حضور', 'AttendanceExcuse' => 'عذر غياب',
        'Supplier' => 'مطبعة/مورد', 'PurchaseOrder' => 'طلب شراء', 'PurchaseOrderEvent' => 'حدث طلب شراء', 'SupplierPayment' => 'دفعة للمطبعة',
        'FeeItem' => 'بند رسوم', 'StudentCharge' => 'رسوم/خصم طالب', 'StudentPayment' => 'سند قبض', 'StudentFeePlan' => 'اشتراك رسوم شهرية',
    ];

    /** أسماء الحقول بالعربية (ما لم يرد هنا يظهر باسمه) */
    public const FIELDS = [
        'name' => 'الاسم', 'score' => 'الدرجة', 'title' => 'العنوان', 'is_active' => 'مفعّل', 'section_id' => 'الشعبة',
        'subject_id' => 'المادة', 'teacher_id' => 'المدرس', 'student_id' => 'الطالب', 'user_id' => 'المستخدم',
        'assessment_component_id' => 'العنصر', 'max_score' => 'الدرجة العظمى', 'national_id' => 'رقم الهوية',
        'phone' => 'الجوال', 'phone2' => 'جوال 2', 'gender' => 'الجنس', 'username' => 'اسم المستخدم', 'role' => 'الدور',
        'password' => 'كلمة المرور', 'permissions' => 'الصلاحيات', 'enrollment_status' => 'حالة الطالب', 'status_reason' => 'السبب',
        'status' => 'الحالة', 'amount' => 'المبلغ', 'value' => 'القيمة', 'occurred_at' => 'الوقت', 'type' => 'النوع',
        'note' => 'ملاحظة', 'body' => 'النص', 'is_published' => 'منشور', 'results_published' => 'النتائج منشورة',
        'must_change_password' => 'إجبار تغيير كلمة المرور', 'suspended_at' => 'إيقاف الحساب', 'suspension_reason' => 'سبب الإيقاف',
        'portal_features_off' => 'مزايا معطّلة', 'job_title' => 'الوظيفة', 'sort_order' => 'الترتيب',
    ];

    /** حقول لا تُعرض قيمتها */
    private const SECRET = ['password', 'initial_password', 'remember_token', 'token'];

    /** حقول لا تستحق التسجيل وحدها */
    private const IGNORE = ['updated_at', 'created_at', 'last_login_at', 'remember_token', 'integrity_log', 'synced_at', 'status_at', 'password_issued_at'];

    public static function model(string $action, Model $m): void
    {
        if (! self::$enabled || $m instanceof ActivityLog) {
            return;
        }
        $type = class_basename($m);
        $changes = null;
        if ($action === 'updated') {
            $changes = [];
            foreach ($m->getChanges() as $field => $new) {
                if (in_array($field, self::IGNORE, true)) {
                    continue;
                }
                $old = $m->getOriginal($field);
                $changes[] = [
                    'f' => self::FIELDS[$field] ?? $field,
                    'o' => self::value($field, $old),
                    'n' => self::value($field, $new),
                ];
            }
            if (! $changes) {
                return; // تعديل حقول داخلية فقط
            }
        }
        $label = self::MODELS[$type] ?? $type;
        self::write($action, $label.': '.self::name($m), $type, $m->getKey(), $changes ?: null);
    }

    public static function write(string $action, string $description, ?string $type = null, $id = null, ?array $changes = null, ?array $actor = null): void
    {
        if (! self::$enabled) {
            return;
        }
        try {
            $actor ??= self::actor();
            $req = app()->runningInConsole() ? null : request();
            ActivityLog::create([
                'actor_type' => $actor['type'], 'actor_id' => $actor['id'], 'actor_name' => $actor['name'], 'actor_role' => $actor['role'],
                'action' => $action, 'subject_type' => $type, 'subject_id' => is_numeric($id) ? $id : null,
                'description' => Str::limit($description, 495),
                'changes' => $changes,
                'ip' => $req?->ip(),
                'url' => $req ? Str::limit($req->method().' '.$req->path(), 295) : null,
            ]);
            self::prune();
        } catch (\Throwable $e) {
            // السجل لا يجب أن يعطّل أي عملية
            report($e);
        }
    }

    public static function actor(): array
    {
        $u = Auth::guard('web')->user();
        if ($u) {
            return ['type' => 'user', 'id' => $u->id, 'name' => $u->name, 'role' => $u->role];
        }
        $s = Auth::guard('student')->user();
        if ($s) {
            return ['type' => 'student', 'id' => $s->id, 'name' => $s->name, 'role' => 'student'];
        }

        return ['type' => 'system', 'id' => null, 'name' => app()->runningInConsole() ? 'النظام (أمر)' : 'زائر', 'role' => null];
    }

    /** حذف ما مضى عليه أكثر من أسبوع — مرة واحدة يومياً على الأكثر */
    public static function prune(bool $force = false): int
    {
        if (! $force && ! Cache::add('activity-logs-pruned', 1, now()->addDay())) {
            return 0;
        }

        return ActivityLog::where('created_at', '<', now()->subDays(ActivityLog::KEEP_DAYS))->delete();
    }

    /** وصف مقروء للسجل المتأثر */
    public static function name(Model $m): string
    {
        $type = class_basename($m);
        try {
            return match ($type) {
                'Mark' => trim(($m->student?->name ?? '#'.$m->student_id).' – '.(\App\Models\Subject::find($m->subject_id)?->name ?? '').' – '.(\App\Models\AssessmentComponent::find($m->assessment_component_id)?->name ?? '').': '.self::value('score', $m->score)),
                'TeachingAssignment' => ($m->teacher?->name ?? '').' ← '.($m->subject?->name ?? '').' / '.($m->section?->full_name ?? ''),
                'Setting' => (string) $m->key.' = '.Str::limit((string) $m->value, 80),
                'AttendanceRecord' => ($m->user?->name ?? '').' – '.($m->type === 'in' ? 'حضور' : 'مغادرة').' '.$m->occurred_at?->format('Y-m-d H:i'),
                'AttendanceExcuse' => ($m->user?->name ?? '').' – '.$m->date?->format('Y-m-d'),
                'StudentNote' => ($m->student?->name ?? '').' – '.Str::limit((string) ($m->body ?? ''), 60),
                'QuizAttempt' => ($m->student?->name ?? '').' – '.($m->quiz?->title ?? ''),
                'MarkApproval' => (\App\Models\Section::find($m->section_id)?->full_name ?? '').' – '.(\App\Models\Subject::find($m->subject_id)?->name ?? '').' – '.(\App\Models\AssessmentComponent::find($m->assessment_component_id)?->name ?? ''),
                'Section' => (string) ($m->full_name ?? $m->name),
                'PurchaseOrder' => ($m->number ?? '').' '.$m->title,
                'SupplierPayment' => ($m->supplier?->name ?? '').' – '.$m->amount,
                'StudentCharge' => ($m->student?->name ?? '').' – '.$m->description.' – '.$m->amount,
                'StudentPayment' => ($m->student?->name ?? '').' – '.$m->amount.' ('.$m->receipt_no.')',
                default => (string) ($m->name ?? $m->title ?? '#'.$m->getKey()),
            };
        } catch (\Throwable $e) {
            return '#'.$m->getKey();
        }
    }

    private static function value(string $field, $v): string
    {
        if (in_array($field, self::SECRET, true)) {
            return $v === null ? '—' : '••••';
        }
        if ($v === null || $v === '') {
            return '—';
        }
        if (is_bool($v) || in_array($field, ['is_active', 'is_published', 'results_published', 'must_change_password', 'show_phone_to_students'], true)) {
            return $v ? 'نعم' : 'لا';
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i');
        }
        if (is_array($v)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE);
        }
        if (is_numeric($v) && str_contains((string) $v, '.')) {
            $v = rtrim(rtrim((string) $v, '0'), '.');
        }
        $lookup = ['section_id' => \App\Models\Section::class, 'subject_id' => \App\Models\Subject::class, 'teacher_id' => \App\Models\User::class,
            'user_id' => \App\Models\User::class, 'student_id' => \App\Models\Student::class];
        if (isset($lookup[$field]) && is_numeric($v)) {
            $o = $lookup[$field]::find($v);
            if ($o) {
                return (string) ($o->full_name ?? $o->name);
            }
        }

        return Str::limit((string) $v, 200);
    }
}
