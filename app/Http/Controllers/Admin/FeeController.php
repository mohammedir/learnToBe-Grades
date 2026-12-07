<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeeItem;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\StudentCharge;
use App\Models\StudentPayment;
use App\Services\FeeLedger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** المالية ← رسوم الطلاب: المستحقات والخصومات والمقبوضات وأرصدة الطلاب */
class FeeController extends Controller
{
    /** الطلاب وأرصدتهم */
    public function index(Request $request)
    {
        \App\Services\MonthlyBilling::runDaily();
        $f = $request->only(['grade', 'section', 'status', 'q', 'inactive', 'sort']);
        $q = $this->filtered($f);
        $all = (clone $q)->get();
        $totals = [
            'due' => $all->sum(fn ($s) => FeeLedger::due($s)),
            'paid' => $all->sum(fn ($s) => (float) $s->paid),
            'balance' => $all->sum(fn ($s) => max(0, FeeLedger::balance($s))),
            'debtors' => $all->filter(fn ($s) => FeeLedger::balance($s) > 0)->count(),
            'cleared' => $all->filter(fn ($s) => FeeLedger::due($s) > 0 && FeeLedger::balance($s) <= 0)->count(),
            'count' => $all->count(),
        ];
        $byGrade = $all->groupBy(fn ($s) => $s->section?->gradeLevel?->name ?? '—')->map(fn ($g) => [
            'due' => $g->sum(fn ($s) => FeeLedger::due($s)), 'paid' => $g->sum(fn ($s) => (float) $s->paid), 'n' => $g->count(),
        ]);

        $sorted = match ($f['sort'] ?? 'balance') {
            'name' => $all->sortBy('name'),
            'paid' => $all->sortByDesc(fn ($s) => (float) $s->paid),
            default => $all->sortByDesc(fn ($s) => FeeLedger::balance($s)),
        };
        $page = max(1, (int) $request->query('page', 1));
        $students = new \Illuminate\Pagination\LengthAwarePaginator($sorted->forPage($page, 50)->values(), $sorted->count(), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('admin.fees.index', [
            'students' => $students, 'totals' => $totals, 'byGrade' => $byGrade, 'f' => $f,
            'grades' => GradeLevel::orderBy('sort_order')->with('sections')->get(),
            'itemsCount' => FeeItem::count(),
        ]);
    }

    public function export(Request $request)
    {
        $f = $request->only(['grade', 'section', 'status', 'q', 'inactive']);
        $students = $this->filtered($f)->get()->sortBy(fn ($s) => sprintf('%05d|%s|%s', $s->section?->gradeLevel?->sort_order ?? 0, $s->section?->name, $s->name))->values();
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet();
        $ws->setTitle('أرصدة الطلاب');
        $ws->setRightToLeft(true);
        $head = ['م', 'اسم الطالب', 'رقم الهوية', 'الصف', 'الشعبة', 'جوال ولي الأمر', 'الرسوم', 'الخصومات', 'المستحق', 'المدفوع', 'المتبقي', 'الحالة'];
        $rows = [$head];
        foreach ($students as $i => $s) {
            $bal = FeeLedger::balance($s);
            $rows[] = [$i + 1, $s->name, (string) $s->national_id, $s->section?->gradeLevel?->name, $s->section?->full_name, (string) $s->phone,
                (float) $s->charged, (float) $s->discounted, FeeLedger::due($s), (float) $s->paid, $bal,
                FeeLedger::due($s) <= 0 ? 'لا رسوم' : ($bal <= 0 ? ($bal < 0 ? 'مسدّد (رصيد زائد)' : 'مسدّد') : ((float) $s->paid > 0 ? 'مسدّد جزئياً' : 'غير مسدّد'))];
        }
        $n = count($rows) + 1;
        $rows[] = ['', 'الإجمالي', '', '', '', '', "=SUM(G3:G{$n})", "=SUM(H3:H{$n})", "=SUM(I3:I{$n})", "=SUM(J3:J{$n})", "=SUM(K3:K{$n})", ''];
        $ws->mergeCells('A1:L1');
        $ws->setCellValue('A1', 'مدرسة تعلم لتكون الخاصة — أرصدة رسوم الطلاب — '.now()->format('Y/m/d'));
        $ws->getStyle('A1:L1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('FFFFFF');
        $ws->getStyle('A1:L1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F3864');
        $ws->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->fromArray($rows, null, 'A2', true);
        $end = count($rows) + 1;
        $ws->getStyle('A2:L2')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $ws->getStyle('A2:L2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2F5DA8');
        $ws->getStyle("A2:L{$end}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('B7C3D6');
        $ws->getStyle("A2:L{$end}")->getFont()->setName('Arial');
        $ws->getStyle("G3:K{$end}")->getNumberFormat()->setFormatCode('#,##0.00');
        $ws->getStyle("K3:K{$end}")->getFont()->setBold(true);
        $ws->getStyle("A{$end}:L{$end}")->getFont()->setBold(true);
        $ws->getStyle("A{$end}:L{$end}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF2F9');
        foreach (['A' => 5, 'B' => 30, 'C' => 13, 'D' => 14, 'E' => 26, 'F' => 13, 'G' => 11, 'H' => 11, 'I' => 11, 'J' => 11, 'K' => 11, 'L' => 16] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->freezePane('C3');
        $ws->setAutoFilter('A2:L'.($end - 1));

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'أرصدة رسوم الطلاب '.now()->format('Y-m-d').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function filtered(array $f)
    {
        return FeeLedger::withTotals(Student::with('section.gradeLevel'))
            ->when(empty($f['inactive']), fn ($w) => $w->where('is_active', true))
            ->when($f['section'] ?? null, fn ($w, $v) => $w->where('section_id', $v))
            ->when($f['grade'] ?? null, fn ($w, $v) => $w->whereHas('section', fn ($s) => $s->where('grade_level_id', $v)))
            ->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($x) => $x->where('name', 'like', "%{$v}%")->orWhere('national_id', 'like', "%{$v}%")))
            ->when($f['status'] ?? null, function ($w, $v) {
                $bal = '(COALESCE((SELECT SUM(amount) FROM student_charges c WHERE c.student_id = students.id AND c.kind = \'charge\'),0)'
                    .' - COALESCE((SELECT SUM(amount) FROM student_charges c WHERE c.student_id = students.id AND c.kind = \'discount\'),0)'
                    .' - COALESCE((SELECT SUM(amount) FROM student_payments p WHERE p.student_id = students.id),0))';
                $paid = 'COALESCE((SELECT SUM(amount) FROM student_payments p WHERE p.student_id = students.id),0)';
                match ($v) {
                    'debt' => $w->whereRaw("{$bal} > 0"),
                    'unpaid' => $w->whereRaw("{$bal} > 0")->whereRaw("{$paid} = 0"),
                    'partial' => $w->whereRaw("{$bal} > 0")->whereRaw("{$paid} > 0"),
                    'cleared' => $w->whereRaw("{$bal} <= 0")->whereHas('charges'),
                    'none' => $w->whereDoesntHave('charges'),
                    default => null,
                };
            });
    }

    /** حساب طالب واحد */
    public function student(Student $student)
    {
        $student->load('section.gradeLevel');
        \App\Services\MonthlyBilling::run($student);

        return view('admin.fees.student', [
            'student' => $student,
            'st' => FeeLedger::statement($student),
            'items' => FeeItem::where('is_active', true)->get(),
            'grid' => \App\Services\MonthlyBilling::grid($student),
        ]);
    }

    /** تاريخ التحاق الطالب، مع نقل بداية استحقاق اشتراكاته الشهرية إليه (اختياري) */
    public function joined(Request $request, Student $student)
    {
        $data = $request->validate(['joined_at' => ['nullable', 'date']], [], ['joined_at' => 'تاريخ الالتحاق']);
        $student->update(['joined_at' => $data['joined_at'] ?? null]);
        $moved = 0;
        if ($request->boolean('move_plans') && $student->joined_at) {
            foreach ($student->feePlans()->with('feeItem')->get() as $plan) {
                $start = \App\Services\MonthlyBilling::defaultStart($plan->feeItem, $student);
                if ($plan->start_date->toDateString() !== $start) {
                    $plan->update(['start_date' => $start]);
                    \App\Services\MonthlyBilling::rebuild($plan->setRelation('student', $student));
                    $moved++;
                }
            }
        }

        return back()->with('status', 'حُفظ تاريخ الالتحاق'.($moved ? " وعُدّلت بداية استحقاق {$moved} اشتراك" : '').'.');
    }

    /** اشتراك طالب واحد في بند شهري (طالب جديد مثلاً) بتاريخ بدء خاص */
    public function storePlan(Request $request, Student $student)
    {
        $data = $request->validate([
            'fee_item_id' => ['required', Rule::exists('fee_items', 'id')->where('frequency', 'monthly')],
            'start_date' => ['required', 'date'],
            'monthly_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [], ['fee_item_id' => 'البند الشهري', 'start_date' => 'بداية الاستحقاق']);
        $item = FeeItem::find($data['fee_item_id']);
        if ($student->feePlans()->where('fee_item_id', $item->id)->exists()) {
            return back()->with('warning', 'الطالب مشترك في هذا البند مسبقاً؛ عدّل اشتراكه بدلاً من ذلك.');
        }
        $student->feePlans()->create(['fee_item_id' => $item->id, 'monthly_amount' => $data['monthly_amount'] ?? $item->amount,
            'start_date' => $data['start_date'], 'created_by' => $request->user()->id]);
        \App\Services\MonthlyBilling::run($student);

        return back()->with('status', 'أُضيف الاشتراك الشهري «'.$item->name.'» ابتداءً من '.\Illuminate\Support\Carbon::parse($data['start_date'])->format('Y/m/d').'.');
    }

    /** تعديل اشتراك: المبلغ الشهري، بداية الاستحقاق، نهايته، أو إيقافه */
    public function updatePlan(Request $request, \App\Models\StudentFeePlan $plan)
    {
        $data = $request->validate([
            'monthly_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ], [], ['monthly_amount' => 'المبلغ الشهري', 'start_date' => 'بداية الاستحقاق', 'end_date' => 'نهاية الاستحقاق']);
        $plan->update($data + ['end_date' => $data['end_date'] ?? null, 'is_active' => $request->boolean('is_active', true)]);
        \App\Services\MonthlyBilling::rebuild($plan->load('student'));

        return back()->with('status', 'حُفظ الاشتراك وأُعيد حساب أشهره. الدفعات السابقة محفوظة وتوزَّع على الأشهر تلقائياً.');
    }

    public function destroyPlan(\App\Models\StudentFeePlan $plan)
    {
        $plan->delete(); // تُحذف مستحقات أشهره، والدفعات تبقى رصيداً للطالب

        return back()->with('status', 'أُلغي الاشتراك الشهري وحُذفت مستحقات أشهره. الدفعات بقيت في حساب الطالب.');
    }

    public function statementPrint(Student $student)
    {
        $student->load('section.gradeLevel');

        return view('admin.fees.statement-print', ['student' => $student, 'st' => FeeLedger::statement($student)]);
    }

    public function storePayment(Request $request, Student $student)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(StudentPayment::METHODS))],
            'payer_name' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['amount' => 'المبلغ', 'paid_at' => 'تاريخ الدفع', 'method' => 'طريقة الدفع']);
        $p = $student->payments()->create($data + ['recorded_by' => $request->user()->id]);

        return redirect()->route('admin.fees.student', $student)->with('status', 'سُجّلت الدفعة — سند قبض '.$p->receipt_no.'.')->with('receipt', $p->id);
    }

    public function storeCharge(Request $request, Student $student)
    {
        $data = $request->validate([
            'kind' => ['required', 'in:charge,discount'],
            'fee_item_id' => ['nullable', 'exists:fee_items,id'],
            'description' => ['nullable', 'string', 'max:255', 'required_without:fee_item_id'],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:1000000', 'required_without:fee_item_id'],
            'due_date' => ['nullable', 'date'],
        ], ['description.required_without' => 'اكتب البيان أو اختر بند رسوم.', 'amount.required_without' => 'اكتب المبلغ.'], ['amount' => 'المبلغ']);
        $item = ! empty($data['fee_item_id']) ? FeeItem::find($data['fee_item_id']) : null;
        $student->charges()->create([
            'kind' => $data['kind'],
            'fee_item_id' => $item?->id,
            'description' => $data['description'] ?: ($data['kind'] === 'discount' ? 'خصم على ' : '').$item?->name,
            'amount' => $data['amount'] ?? $item?->amount,
            'due_date' => $data['due_date'] ?? $item?->due_date,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('status', $data['kind'] === 'discount' ? 'أُضيف الخصم.' : 'أُضيف المستحق.');
    }

    public function destroyCharge(StudentCharge $charge)
    {
        $charge->delete();

        return back()->with('status', 'حُذف البند من حساب الطالب.');
    }

    public function destroyPayment(StudentPayment $payment)
    {
        $no = $payment->receipt_no;
        $payment->delete();

        return back()->with('status', "أُلغي سند القبض {$no}.");
    }

    public function receipt(StudentPayment $payment)
    {
        $payment->load(['student.section.gradeLevel', 'recorder']);
        $student = FeeLedger::withTotals(Student::whereKey($payment->student_id))->first();

        return view('admin.fees.receipt', ['p' => $payment, 'balance' => FeeLedger::balance($student)]);
    }

    // ===== بنود الرسوم =====
    public function items()
    {
        return view('admin.fees.items', [
            'items' => FeeItem::with('gradeLevel')->withCount(['charges', 'plans'])->withSum('charges', 'amount')->orderByDesc('is_active')->orderBy('name')->get(),
            'grades' => GradeLevel::orderBy('sort_order')->get(),
        ]);
    }

    public function storeItem(Request $request)
    {
        $data = $this->itemData($request);
        $item = FeeItem::create($data);

        return back()->with('status', 'أُضيف بند «'.$item->name.'». اضغط «تطبيق على الطلاب» لإضافته لحساباتهم.');
    }

    public function updateItem(Request $request, FeeItem $item)
    {
        $item->update($this->itemData($request));

        return back()->with('status', 'تم حفظ «'.$item->name.'». (المبالغ المضافة سابقاً للطلاب لا تتغير)');
    }

    /** إضافة البند لكل طالب منتظم في نطاقه لم يُضف له من قبل */
    public function applyItem(Request $request, FeeItem $item)
    {
        if ($item->isMonthly()) {
            $n = \App\Services\MonthlyBilling::enroll($item, $request->user()->id);

            return back()->with('status', $n ? "اشترك {$n} طالب في «{$item->name}». بداية استحقاق كل طالب = بداية البند أو تاريخ التحاقه إن كان بعدها، وتُضاف الأشهر لحساباتهم عند حلول كل شهر."
                : 'كل الطلاب في نطاق هذا البند مشتركون مسبقاً.');
        }
        $students = Student::where('is_active', true)
            ->when($item->grade_level_id, fn ($w) => $w->whereHas('section', fn ($s) => $s->where('grade_level_id', $item->grade_level_id)))
            ->whereDoesntHave('charges', fn ($c) => $c->where('fee_item_id', $item->id)->where('kind', 'charge'))->get();
        foreach ($students as $s) {
            $s->charges()->create(['kind' => 'charge', 'fee_item_id' => $item->id, 'description' => $item->name, 'amount' => $item->amount,
                'due_date' => $item->due_date, 'created_by' => $request->user()->id]);
        }

        return back()->with('status', $students->count() ? "أُضيف «{$item->name}» لـ{$students->count()} طالب." : 'كل الطلاب في نطاق هذا البند أُضيف لهم مسبقاً.');
    }

    /** إظهار الرسوم (الأشهر والمتبقي) للطالب وولي الأمر في البوابة */
    public function portalToggle(Request $request)
    {
        \App\Models\Setting::put('fees_in_portal', $request->boolean('show') ? '1' : '0');

        return back()->with('status', $request->boolean('show') ? 'أصبحت الرسوم الشهرية والمتبقي تظهر للطالب في البوابة.' : 'أُخفيت الرسوم عن بوابة الطالب.');
    }

    public function destroyItem(FeeItem $item)
    {
        if ($item->charges()->exists() || $item->plans()->exists()) {
            return back()->with('warning', 'لا يمكن حذف بند أُضيف لحسابات طلاب. أوقفه بدلاً من ذلك، أو احذفه من حسابات الطلاب أولاً.');
        }
        $item->delete();

        return back()->with('status', 'حُذف البند.');
    }

    private function itemData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_level_id' => ['nullable', 'exists:grade_levels,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'frequency' => ['nullable', 'in:once,monthly'],
            'start_month' => ['nullable', 'required_if:frequency,monthly', 'date_format:Y-m'],
            'end_month' => ['nullable', 'required_if:frequency,monthly', 'date_format:Y-m'],
            'due_date' => ['nullable', 'date'],
        ], ['start_month.required_if' => 'حدّد شهر بداية الرسوم الشهرية.', 'end_month.required_if' => 'حدّد شهر نهاية الرسوم الشهرية.'],
            ['name' => 'اسم البند', 'amount' => 'المبلغ', 'due_date' => 'تاريخ الاستحقاق']);
        $monthly = ($d['frequency'] ?? 'once') === 'monthly';
        if ($monthly && $d['end_month'] < $d['start_month']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['end_month' => 'شهر النهاية يجب أن يكون بعد شهر البداية.']);
        }

        return [
            'name' => $d['name'], 'grade_level_id' => $d['grade_level_id'] ?? null, 'amount' => $d['amount'],
            'frequency' => $monthly ? 'monthly' : 'once',
            'start_month' => $monthly ? $d['start_month'].'-01' : null,
            'end_month' => $monthly ? $d['end_month'].'-01' : null,
            'due_date' => $monthly ? null : ($d['due_date'] ?? null),
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    // ===== المقبوضات =====
    public function payments(Request $request)
    {
        $f = $request->only(['from', 'to', 'method', 'by']);
        $from = $f['from'] ?? now()->startOfMonth()->toDateString();
        $to = $f['to'] ?? now()->toDateString();
        $q = StudentPayment::with(['student.section.gradeLevel', 'recorder'])->whereBetween('paid_at', [$from, $to])
            ->when($f['method'] ?? null, fn ($w, $v) => $w->where('method', $v))
            ->when($f['by'] ?? null, fn ($w, $v) => $w->where('recorded_by', $v));
        $all = (clone $q)->get();

        return view('admin.fees.payments', [
            'payments' => $q->latest('paid_at')->latest('id')->paginate(50)->withQueryString(),
            'sum' => $all->sum('amount'), 'count' => $all->count(),
            'byDay' => $all->groupBy(fn ($p) => $p->paid_at->toDateString())->map->sum('amount')->sortKeysDesc()->take(10),
            'byMethod' => $all->groupBy('method')->map->sum('amount'),
            'recorders' => \App\Models\User::whereIn('id', StudentPayment::distinct()->pluck('recorded_by')->filter())->orderBy('name')->get(),
            'f' => $f + ['from' => $from, 'to' => $to],
        ]);
    }
}
