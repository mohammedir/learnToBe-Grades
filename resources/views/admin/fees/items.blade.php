@extends('layouts.app')
@section('title', 'بنود الرسوم')
@section('module', 'fees')
@section('content')
@include('admin.fees._tabs')
@php($M = fn ($v) => \App\Support\Money::fmt($v))
<div class="page-head"><div><h1>بنود الرسوم</h1><div class="sub">عرّف الرسوم (الدراسية لكل صف، المواصلات، الزي…) ثم «تطبيق على الطلاب» لإضافتها لحساب كل طالب منتظم في نطاقها. الطالب الجديد يُضاف له البند بالضغط على «تطبيق» مرة أخرى (لا يتكرر لمن أُضيف له).</div></div></div>

@perm('fees', 'edit')
<form class="panel inline" method="post" action="{{ route('admin.fees.items.store') }}">
    @csrf
    <input name="name" required maxlength="255" placeholder="اسم البند، مثل: الرسوم الدراسية 2026/2027" aria-label="اسم البند" style="min-width:260px">
    <select name="grade_level_id" aria-label="الصف"><option value="">كل الصفوف</option>@foreach($grades as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select>
    <input type="number" name="amount" min="0.01" step="0.01" required placeholder="المبلغ" aria-label="المبلغ" style="max-width:130px">
    <label class="date-f">الاستحقاق <input type="date" name="due_date"></label>
    <button class="btn primary" type="submit">+ إضافة بند</button>
</form>
@endperm

<div class="scroll"><table>
    <thead><tr><th>البند</th><th>الصف</th><th class="num">المبلغ</th><th>الاستحقاق</th><th class="c">طُبّق على</th><th class="num">إجمالي المستحق</th><th class="c">الحالة</th><th></th></tr></thead>
    <tbody>
    @forelse($items as $it)
        <tr>
            <td><b>{{ $it->name }}</b></td>
            <td>{{ $it->scope_label }}</td>
            <td class="num">{{ $M($it->amount) }}</td>
            <td class="muted">{{ $it->due_date?->format('Y/m/d') ?? '—' }}</td>
            <td class="c">{{ $it->charges_count }} طالب</td>
            <td class="num">{{ $M($it->charges_sum_amount) }}</td>
            <td class="c">@if($it->is_active)<span class="pill done">فعّال</span>@else<span class="pill off">موقوف</span>@endif</td>
            <td>
                @perm('fees', 'edit')
                <div class="inline" style="flex-wrap:nowrap;justify-content:flex-end">
                    <form method="post" action="{{ route('admin.fees.items.apply', $it) }}" onsubmit="return confirm('إضافة «{{ $it->name }}» لكل طالب منتظم في {{ $it->scope_label }} لم يُضف له بعد؟')">@csrf<button class="btn sm primary" type="submit">تطبيق على الطلاب</button></form>
                    <details class="day-edit"><summary class="btn sm">✎</summary>
                        <form class="form" method="post" action="{{ route('admin.fees.items.update', $it) }}">
                            @csrf @method('put')
                            <input name="name" value="{{ $it->name }}" required maxlength="255" aria-label="اسم البند">
                            <select name="grade_level_id" aria-label="الصف"><option value="">كل الصفوف</option>@foreach($grades as $g)<option value="{{ $g->id }}" @selected($it->grade_level_id == $g->id)>{{ $g->name }}</option>@endforeach</select>
                            <input type="number" name="amount" min="0.01" step="0.01" value="{{ $it->amount }}" required aria-label="المبلغ">
                            <input type="date" name="due_date" value="{{ $it->due_date?->toDateString() }}" aria-label="الاستحقاق">
                            <input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($it->is_active)> فعّال</label>
                            <span class="hint">تغيير المبلغ لا يغيّر ما أُضيف للطلاب سابقاً.</span>
                            <div class="inline"><button class="btn sm primary" type="submit">حفظ</button></div>
                        </form>
                        @unless($it->charges_count)<form method="post" action="{{ route('admin.fees.items.destroy', $it) }}" onsubmit="return confirm('حذف البند؟')">@csrf @method('delete')<button class="linkbtn danger-link" type="submit">حذف البند</button></form>@endunless
                    </details>
                </div>
                @endperm
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="c muted">لا توجد بنود بعد.</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection
