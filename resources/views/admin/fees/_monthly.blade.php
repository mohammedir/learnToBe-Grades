{{-- الرسوم الشهرية لطالب: $student, $grid, $items --}}
@php($M = fn ($v) => \App\Support\Money::fmt($v))
@php($MS = \App\Services\MonthlyBilling::STATUS)
@php($monthlyItems = $items->filter->isMonthly())
<section class="panel">
    <div class="inline" style="justify-content:space-between">
        <h2 style="margin:0">الرسوم الشهرية</h2>
        @perm('fees', 'edit')
        <form class="inline" method="post" action="{{ route('admin.fees.joined', $student) }}">
            @csrf @method('put')
            <label class="date-f">تاريخ الالتحاق <input type="date" name="joined_at" value="{{ $student->joined_at?->toDateString() }}"></label>
            <label class="check small"><input type="checkbox" name="move_plans" value="1" checked> بدء الاستحقاق منه</label>
            <button class="btn sm" type="submit">حفظ</button>
        </form>
        @else
            <span class="muted small">تاريخ الالتحاق: {{ $student->joined_at?->format('Y/m/d') ?? '—' }}</span>
        @endperm
    </div>

    @forelse($grid as $g)
        @php($plan = $g['plan'])
        @php($months = $g['months'])
        <div class="plan-box">
            <div class="plan-head">
                <h3>{{ $plan->feeItem?->name }}</h3>
                <span>{{ $M($plan->monthly_amount) }} شهرياً</span>
                <span class="muted">يُستحق يوم {{ $plan->start_date->day }} من كل شهر · من {{ $plan->start_date->format('Y/m/d') }}@if($plan->end_date) إلى {{ $plan->end_date->format('Y/m/d') }}@endif</span>
                @unless($plan->is_active)<span class="pill off">موقوف</span>@endunless
                <span class="spacer"></span>
                <span class="small">مدفوع {{ $months->where('status', 'paid')->count() }} · متأخر <b style="color:var(--bad)">{{ $months->where('status', 'late')->count() }}</b> · قادم {{ $months->where('status', 'upcoming')->count() }}</span>
            </div>
            <div class="month-grid">
                @foreach($months as $mo)
                    <div class="mcell {{ $mo['status'] }}" title="{{ $mo['start']->format('Y/m/d') }} – {{ $mo['end']->format('Y/m/d') }}">
                        <b>{{ $mo['start']->locale('ar')->translatedFormat('F Y') }}</b>
                        @if($mo['start']->day !== 1)<small>{{ $mo['start']->format('j/n') }} – {{ $mo['end']->format('j/n') }}</small>@endif
                        <span class="amt">{{ $mo['status'] === 'partial' ? $M($mo['paid']).' من '.$M($mo['amount']) : $M($mo['amount']) }}</span>
                        <span class="pill {{ $MS[$mo['status']][1] }}" style="width:fit-content">{{ $MS[$mo['status']][0] }}</span>
                    </div>
                @endforeach
            </div>
            @perm('fees', 'edit')
            <details class="day-edit" style="margin-top:8px">
                <summary class="btn sm">✎ تعديل الاشتراك</summary>
                <form class="form" method="post" action="{{ route('admin.fees.plans.update', $plan) }}">
                    @csrf @method('put')
                    <label class="small">المبلغ الشهري<input type="number" name="monthly_amount" min="0" step="0.01" value="{{ $plan->monthly_amount }}" required></label>
                    <label class="small">بداية الاستحقاق (يوم التحاقه)<input type="date" name="start_date" value="{{ $plan->start_date->toDateString() }}" required></label>
                    <label class="small">نهاية الاستحقاق (اختياري)<input type="date" name="end_date" value="{{ $plan->end_date?->toDateString() }}"></label>
                    <input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($plan->is_active)> فعّال</label>
                    <span class="hint">يُعاد حساب الأشهر، والدفعات السابقة تبقى وتوزَّع على الأشهر من الأقدم.</span>
                    <div class="inline"><button class="btn sm primary" type="submit">حفظ</button></div>
                </form>
                <form method="post" action="{{ route('admin.fees.plans.destroy', $plan) }}" onsubmit="return confirm('إلغاء الاشتراك وحذف مستحقات أشهره؟ الدفعات تبقى رصيداً للطالب.')">@csrf @method('delete')<button class="linkbtn danger-link" type="submit">إلغاء الاشتراك</button></form>
            </details>
            @endperm
        </div>
    @empty
        <p class="muted">الطالب غير مشترك في أي رسوم شهرية.</p>
    @endforelse

    @perm('fees', 'edit')
    @if($monthlyItems->isNotEmpty())
    <form class="inline" method="post" action="{{ route('admin.fees.plans.store', $student) }}" style="margin-top:8px">
        @csrf
        <select name="fee_item_id" required aria-label="البند الشهري"><option value="">إضافة اشتراك شهري…</option>@foreach($monthlyItems as $it)<option value="{{ $it->id }}">{{ $it->name }} ({{ $M($it->amount) }})</option>@endforeach</select>
        <label class="date-f">يبدأ من <input type="date" name="start_date" required value="{{ ($student->joined_at ?? now())->toDateString() }}"></label>
        <input type="number" name="monthly_amount" min="0" step="0.01" placeholder="المبلغ (من البند)" aria-label="المبلغ الشهري" style="max-width:140px">
        <button class="btn sm primary" type="submit">إضافة</button>
    </form>
    @endif
    @endperm
</section>
