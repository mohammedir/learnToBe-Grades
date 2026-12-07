@extends('layouts.app')
@section('title', 'المقبوضات')
@section('module', 'fees')
@section('content')
@include('admin.fees._tabs')
@php($M = fn ($v) => \App\Support\Money::fmt($v))
<div class="page-head"><div><h1>المقبوضات</h1><div class="sub">كل الدفعات المستلمة من أولياء الأمور في الفترة المحددة، ومن سجّلها.</div></div></div>
<form class="panel filter-panel compact" method="get">
    <div class="filter-row">
        <label class="date-f">من <input type="date" name="from" value="{{ $f['from'] }}"></label>
        <label class="date-f">إلى <input type="date" name="to" value="{{ $f['to'] }}" max="{{ now()->toDateString() }}"></label>
        <select name="method" aria-label="الطريقة"><option value="">كل الطرق</option>@foreach(\App\Models\StudentPayment::METHODS as $k => $l)<option value="{{ $k }}" @selected(($f['method'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="by" aria-label="سجّلها"><option value="">سجّلها: الكل</option>@foreach($recorders as $u)<option value="{{ $u->id }}" @selected(($f['by'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select>
        <button class="btn" type="submit">عرض</button>
        <a class="btn sm" href="{{ route('admin.fees.payments', ['from' => now()->toDateString(), 'to' => now()->toDateString()]) }}">اليوم</a>
    </div>
</form>
<div class="stats">
    <div class="stat money-due"><b>{{ $M($sum) }}</b><span>مجموع المقبوضات ({{ $count }} سند)</span></div>
    @foreach($byMethod as $k => $v)<div class="stat"><b>{{ $M($v) }}</b><span>{{ \App\Models\StudentPayment::METHODS[$k] ?? $k }}</span></div>@endforeach
</div>
<div class="scroll"><table>
    <thead><tr><th>السند</th><th>التاريخ</th><th>الطالب</th><th>الشعبة</th><th class="num">المبلغ</th><th>الطريقة</th><th>الدافع</th><th>سجّلها</th><th></th></tr></thead>
    <tbody>
    @forelse($payments as $p)
        <tr>
            <td dir="ltr" style="text-align:right">{{ $p->receipt_no }}</td>
            <td class="tnum">{{ $p->paid_at->format('Y/m/d') }}</td>
            <td><a class="stu-link" href="{{ route('admin.fees.student', $p->student_id) }}"><b>{{ $p->student?->name }}</b></a></td>
            <td class="muted">{{ $p->student?->section?->full_name }}</td>
            <td class="num"><b>{{ $M($p->amount) }}</b></td>
            <td>{{ $p->method_label }}</td>
            <td>{{ $p->payer_name ?: '—' }}</td>
            <td class="muted small">{{ $p->recorder?->name ?? '—' }}<div>{{ $p->created_at->format('Y/m/d H:i') }}</div></td>
            <td><a class="btn sm" target="_blank" href="{{ route('admin.fees.receipt', $p) }}">🖨</a></td>
        </tr>
    @empty
        <tr><td colspan="9" class="c muted">لا توجد مقبوضات في هذه الفترة.</td></tr>
    @endforelse
    </tbody>
</table></div>
<div style="margin-top:12px">{{ $payments->links('partials.pager') }}</div>
@endsection
