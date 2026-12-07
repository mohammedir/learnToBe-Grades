<?php

namespace App\Services;

use App\Models\FeeItem;
use App\Models\Student;
use App\Models\StudentCharge;
use App\Models\StudentFeePlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * الرسوم الشهرية:
 * - لكل طالب «اشتراك» في البند الشهري بتاريخ بدء خاص به (يوم التحاقه، مثلاً 15/12).
 * - كل شهر يبدأ من نفس اليوم: 15/12–14/1 ثم 15/1–14/2 … ومن التحق أول الشهر تبدأ أشهره من يوم 1.
 * - يُضاف مستحق الشهر لحساب الطالب عند حلول بدايته (لا يُحسب عليه شهر لم يبدأ).
 * - الدفعات تُوزَّع على الأشهر بالترتيب (الأقدم أولاً) لمعرفة المدفوع والمتأخر من كل شهر.
 */
class MonthlyBilling
{
    /** دورات الاشتراك الشهرية: [start, end] حتى نهاية البند أو نهاية الاشتراك أو توقف الطالب */
    public static function cycles(StudentFeePlan $plan, ?Carbon $until = null): array
    {
        $item = $plan->feeItem;
        $start = $plan->start_date->copy()->startOfDay();
        $last = $item?->end_month?->copy()->endOfMonth();
        if ($plan->end_date && (! $last || $plan->end_date->lt($last))) {
            $last = $plan->end_date->copy()->endOfDay();
        }
        $student = $plan->student;
        if ($student && ! $student->is_active && $student->status_date && (! $last || $student->status_date->lt($last))) {
            $last = $student->status_date->copy()->subDay()->endOfDay(); // لا رسوم بعد توقف الطالب
        }
        $out = [];
        for ($k = 0; $k < 36; $k++) {
            $s = $start->copy()->addMonthsNoOverflow($k);
            if (($last && $s->gt($last)) || ($until && $s->gt($until))) {
                break;
            }
            $e = $start->copy()->addMonthsNoOverflow($k + 1)->subDay();
            $out[] = [$s, $e];
        }

        return $out;
    }

    public static function label(Carbon $s, Carbon $e): string
    {
        return $s->day === 1
            ? 'شهر '.$s->format('n/Y')
            : 'شهر '.$s->format('n/Y').' ('.$s->format('j/n').' – '.$e->format('j/n').')';
    }

    /** إضافة مستحقات الأشهر التي حلّت ولم تُضف بعد */
    public static function run(?Student $student = null): int
    {
        $n = 0;
        $plans = StudentFeePlan::with(['feeItem', 'student'])->where('is_active', true)
            ->when($student, fn ($q) => $q->where('student_id', $student->id))->get();
        foreach ($plans as $plan) {
            $existing = $plan->charges()->pluck('period_start')->map(fn ($d) => Carbon::parse($d)->toDateString())->flip();
            foreach (self::cycles($plan, now()->endOfDay()) as [$s, $e]) {
                if (isset($existing[$s->toDateString()])) {
                    continue;
                }
                StudentCharge::firstOrCreate(['plan_id' => $plan->id, 'period_start' => $s->toDateString()], [
                    'student_id' => $plan->student_id, 'fee_item_id' => $plan->fee_item_id, 'kind' => 'charge',
                    'description' => ($plan->feeItem?->name ?? 'رسوم شهرية').' – '.self::label($s, $e),
                    'amount' => $plan->monthly_amount, 'due_date' => $s->toDateString(), 'period_end' => $e->toDateString(),
                ]);
                $n++;
            }
        }

        return $n;
    }

    /** يُشغَّل تلقائياً مرة يومياً عند فتح صفحات الرسوم (دون حاجة لـ Cron) */
    public static function runDaily(): void
    {
        if (Cache::add('fees-monthly-billing-'.now()->toDateString(), 1, now()->endOfDay())) {
            self::run();
        }
    }

    /** إنشاء اشتراكات لكل طالب منتظم في نطاق البند الشهري */
    public static function enroll(FeeItem $item, ?int $by = null): int
    {
        $n = 0;
        $students = Student::where('is_active', true)
            ->when($item->grade_level_id, fn ($w) => $w->whereHas('section', fn ($s) => $s->where('grade_level_id', $item->grade_level_id)))
            ->whereDoesntHave('feePlans', fn ($p) => $p->where('fee_item_id', $item->id))->get();
        foreach ($students as $s) {
            StudentFeePlan::create([
                'student_id' => $s->id, 'fee_item_id' => $item->id, 'monthly_amount' => $item->amount,
                'start_date' => self::defaultStart($item, $s), 'created_by' => $by,
            ]);
            $n++;
        }
        self::run();

        return $n;
    }

    /** بداية استحقاق الطالب: بداية البند، أو تاريخ التحاقه إن كان بعدها */
    public static function defaultStart(FeeItem $item, Student $s): string
    {
        $start = $item->start_month?->copy()->startOfMonth() ?? now()->startOfMonth();
        if ($s->joined_at && $s->joined_at->gt($start)) {
            $start = $s->joined_at->copy();
        }

        return $start->toDateString();
    }

    /** إعادة توليد أشهر اشتراك بعد تغيير بدايته أو مبلغه (الدفعات لا تتأثر لأنها توزَّع تلقائياً) */
    public static function rebuild(StudentFeePlan $plan): void
    {
        $plan->charges()->delete();
        self::run($plan->student);
    }

    /**
     * جدول الأشهر لكل اشتراك: المستحق والمدفوع منه وحالته (مدفوع / جزئي / متأخر / مستحق / قادم).
     * التوزيع: مجموع الدفعات والخصومات يُطبَّق على كل المستحقات بالترتيب الزمني.
     */
    public static function grid(Student $student): Collection
    {
        $charges = $student->charges()->where('kind', 'charge')->orderBy('due_date')->orderBy('id')->get();
        $credit = (float) $student->payments()->sum('amount') + (float) $student->charges()->where('kind', 'discount')->sum('amount');
        $paidOf = [];
        foreach ($charges as $c) {
            $p = min($credit, $c->amount);
            $paidOf[$c->id] = round($p, 2);
            $credit = round($credit - $p, 2);
        }
        $today = now()->startOfDay();

        return $student->feePlans()->with('feeItem')->get()->map(function ($plan) use ($charges, $paidOf, $today, $student) {
            $plan->setRelation('student', $student);
            $byStart = $charges->where('plan_id', $plan->id)->keyBy(fn ($c) => $c->period_start?->toDateString());
            $months = collect(self::cycles($plan))->map(function ($cy) use ($byStart, $paidOf, $today, $plan) {
                [$s, $e] = $cy;
                $c = $byStart->get($s->toDateString());
                $amount = $c ? $c->amount : $plan->monthly_amount;
                $paid = $c ? ($paidOf[$c->id] ?? 0) : 0;
                $status = ! $c ? 'upcoming' : ($paid >= $amount ? 'paid' : ($paid > 0 ? 'partial' : ($s->copy()->addDays(10)->lt($today) ? 'late' : 'due')));

                return ['start' => $s, 'end' => $e, 'label' => self::label($s, $e), 'amount' => $amount, 'paid' => $paid, 'status' => $status];
            });

            return ['plan' => $plan, 'months' => $months];
        });
    }

    public const STATUS = [
        'paid' => ['مدفوع', 'done'],
        'partial' => ['جزئي', 'part'],
        'due' => ['مستحق', 'info'],
        'late' => ['متأخر', 'off'],
        'upcoming' => ['قادم', 'none'],
    ];
}
