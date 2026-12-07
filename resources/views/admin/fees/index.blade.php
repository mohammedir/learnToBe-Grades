@extends('layouts.app')
@section('title', 'رسوم الطلاب')
@section('module', 'fees')
@section('content')
@include('admin.fees._tabs')
@php($M = fn ($v) => \App\Support\Money::fmt($v))
@php($L = \App\Services\FeeLedger::class)
@php($pct = $totals['due'] > 0 ? min(100, round($totals['paid'] / $totals['due'] * 100)) : 0)
<section class="fin-hero">
    <div class="fin-hero-main">
        <span class="fin-label">المتبقي على الطلاب</span>
        <b class="fin-big">{{ $M($totals['balance']) }}</b>
        <div class="fin-bar" role="img" aria-label="نسبة التحصيل {{ $pct }}%"><i style="width: {{ $pct }}%"></i></div>
        <span class="fin-small">حُصّل {{ $M($totals['paid']) }} من {{ $M($totals['due']) }} ({{ $pct }}%)</span>
    </div>
    <div class="fin-hero-side">
        <div><span>طلاب عليهم مبالغ</span><b>{{ $totals['debtors'] }}</b></div>
        <div><span>طلاب سدّدوا كاملاً</span><b>{{ $totals['cleared'] }}</b></div>
        <div class="fin-actions">
            @perm('fees', 'edit')<a class="btn" href="{{ route('admin.fees.items') }}">بنود الرسوم</a>@endperm
            <a class="btn ghost" href="{{ route('admin.fees.export', array_filter($f)) }}">⬇ Excel</a>
        </div>
    </div>
</section>

@if(! $itemsCount)
    <div class="alert warn">ابدأ بإضافة بنود الرسوم (مثل: الرسوم الدراسية لكل صف) من <a href="{{ route('admin.fees.items') }}">«بنود الرسوم»</a>، ثم «تطبيق على الطلاب».</div>
@endif

<form class="panel filter-panel compact" method="get">
    <div class="filter-row">
        <input type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="🔍 اسم الطالب أو رقم الهوية" aria-label="بحث">
        <select name="grade" aria-label="الصف" onchange="this.form.submit()"><option value="">كل الصفوف</option>@foreach($grades as $g)<option value="{{ $g->id }}" @selected(($f['grade'] ?? '') == $g->id)>{{ $g->name }}</option>@endforeach</select>
        <select name="section" aria-label="الشعبة" onchange="this.form.submit()"><option value="">كل الشعب</option>@foreach($grades as $g)<optgroup label="{{ $g->name }}">@foreach($g->sections as $s)<option value="{{ $s->id }}" @selected(($f['section'] ?? '') == $s->id)>{{ $g->name }} – {{ $s->short_name }}</option>@endforeach</optgroup>@endforeach</select>
        <select name="status" aria-label="الحالة" onchange="this.form.submit()">
            <option value="">كل الحالات</option>
            @foreach(['debt' => 'عليهم مبالغ', 'unpaid' => 'لم يدفعوا شيئاً', 'partial' => 'مسدّد جزئياً', 'cleared' => 'مسدّد كاملاً', 'none' => 'بلا رسوم'] as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach
        </select>
        <select name="sort" aria-label="الترتيب" onchange="this.form.submit()">
            <option value="balance" @selected(($f['sort'] ?? 'balance') === 'balance')>الأعلى متبقياً</option>
            <option value="paid" @selected(($f['sort'] ?? '') === 'paid')>الأكثر دفعاً</option>
            <option value="name" @selected(($f['sort'] ?? '') === 'name')>الاسم</option>
        </select>
        <label class="check"><input type="checkbox" name="inactive" value="1" @checked(! empty($f['inactive'])) onchange="this.form.submit()"> يشمل غير المنتظمين</label>
        <button class="btn" type="submit">بحث</button>
        @if(array_filter($f))<a class="btn sm" href="{{ route('admin.fees.index') }}">مسح</a>@endif
    </div>
</form>

<div class="scroll"><table class="fees-table">
    <thead><tr><th>الطالب</th><th>الشعبة</th><th class="num">المستحق</th><th class="num">المدفوع</th><th class="num">المتبقي</th><th class="c">الحالة</th><th></th></tr></thead>
    <tbody>
    @forelse($students as $s)
        @php($due = $L::due($s))
        @php($bal = $L::balance($s))
        @php($p = $due > 0 ? min(100, round((float) $s->paid / $due * 100)) : 0)
        <tr>
            <td><a class="stu-link" href="{{ route('admin.fees.student', $s) }}"><b>{{ $s->name }}</b></a>@unless($s->is_active) <span class="pill off">{{ $s->enrollment_label }}</span>@endunless</td>
            <td class="muted">{{ $s->section?->full_name }}</td>
            <td class="num">{{ $M($due) }}</td>
            <td class="num">{{ $M($s->paid) }}<div class="mini-bar"><i style="width: {{ $p }}%"></i></div></td>
            <td class="num"><b @class(['owe' => $bal > 0])>{{ $M($bal) }}</b></td>
            <td class="c">
                @if($due <= 0)<span class="pill none">بلا رسوم</span>
                @elseif($bal <= 0)<span class="pill done">مسدّد</span>
                @elseif((float) $s->paid > 0)<span class="pill part">جزئي {{ $p }}%</span>
                @else<span class="pill off">غير مسدّد</span>@endif
            </td>
            <td class="inline" style="justify-content:flex-end;flex-wrap:nowrap">
                @if($bal > 0 && $s->phone)<a class="wa-mini" target="_blank" rel="noopener" href="{{ $s->whatsappUrl('السلام عليكم ولي أمر الطالب/ة '.$s->name.'، نذكّركم بأن المتبقي من الرسوم المدرسية: '.$M($bal).'. مع الشكر — مدرسة تعلم لتكون الخاصة') }}">تذكير</a>@endif
                <a class="btn sm" href="{{ route('admin.fees.student', $s) }}">الحساب</a>
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="c muted">لا يوجد طلاب بهذه التصفية.</td></tr>
    @endforelse
    </tbody>
</table></div>
<div style="margin-top:12px">{{ $students->links('partials.pager') }}</div>

@if($byGrade->count() > 1)
<details class="panel" style="margin-top:16px">
    <summary><b>التحصيل حسب الصف</b></summary>
    <div class="scroll" style="margin-top:8px"><table>
        <thead><tr><th>الصف</th><th class="c">الطلاب</th><th class="num">المستحق</th><th class="num">المحصّل</th><th class="c">النسبة</th></tr></thead>
        <tbody>@foreach($byGrade as $g => $v)<tr><td>{{ $g }}</td><td class="c">{{ $v['n'] }}</td><td class="num">{{ $M($v['due']) }}</td><td class="num">{{ $M($v['paid']) }}</td><td class="c">{{ $v['due'] > 0 ? round($v['paid'] / $v['due'] * 100).'%' : '—' }}</td></tr>@endforeach</tbody>
    </table></div>
</details>
@endif
@endsection
