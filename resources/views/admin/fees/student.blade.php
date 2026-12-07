@extends('layouts.app')
@section('title', 'رسوم '.$student->name)
@section('module', 'fees')
@section('content')
@include('admin.fees._tabs')
@php($M = fn ($v) => \App\Support\Money::fmt($v))
<div class="page-head">
    <div><h1>{{ $student->name }}</h1><div class="sub">{{ $student->section?->full_name }}@if($student->national_id) · <span dir="ltr">{{ $student->national_id }}</span>@endif @if($student->phone) · جوال ولي الأمر <span dir="ltr">{{ $student->phone }}</span>@endif @unless($student->is_active) · <span class="pill off">{{ $student->enrollment_label }}</span>@endunless</div></div>
    <div class="spacer"></div>
    <a class="btn" target="_blank" href="{{ route('admin.fees.student.print', $student) }}">🖨 كشف حساب</a>
    @if($st['balance'] > 0 && $student->phone)<a class="btn wa-btn" target="_blank" rel="noopener" href="{{ $student->whatsappUrl('السلام عليكم ولي أمر الطالب/ة '.$student->name.'، المتبقي من الرسوم المدرسية: '.$M($st['balance']).'. مع الشكر — مدرسة تعلم لتكون الخاصة') }}">تذكير واتساب</a>@endif
</div>

@if(session('receipt'))
    <div class="alert ok">تم تسجيل الدفعة. <a class="btn sm primary" target="_blank" href="{{ route('admin.fees.receipt', session('receipt')) }}">🖨 طباعة سند القبض</a></div>
@endif

<div class="stats">
    <div class="stat"><b>{{ $M($st['charged']) }}</b><span>الرسوم</span></div>
    <div class="stat"><b>{{ $M($st['discounted']) }}</b><span>الخصومات</span></div>
    <div class="stat"><b>{{ $M($st['paid']) }}</b><span>المدفوع</span></div>
    <div class="stat money-due"><b @class(['owe' => $st['balance'] > 0])>{{ $M($st['balance']) }}</b><span>{{ $st['balance'] < 0 ? 'رصيد زائد للطالب' : 'المتبقي' }}</span></div>
</div>

@include('admin.fees._monthly')

@perm('fees', 'edit')
<div class="grid2 fee-forms">
    <form class="panel form" method="post" action="{{ route('admin.fees.payments.store', $student) }}">
        @csrf
        <h2>تسجيل دفعة (سند قبض)</h2>
        <div class="po-grid">
            <div class="field"><label for="p-amount">المبلغ ({{ \App\Support\Money::currency() }})</label><input id="p-amount" type="number" name="amount" min="0.01" step="0.01" inputmode="decimal" required value="{{ old('amount', $st['balance'] > 0 ? $st['balance'] : '') }}"></div>
            <div class="field"><label for="p-date">التاريخ</label><input id="p-date" type="date" name="paid_at" required max="{{ now()->toDateString() }}" value="{{ old('paid_at', now()->toDateString()) }}"></div>
            <div class="field"><label for="p-method">الطريقة</label><select id="p-method" name="method">@foreach(\App\Models\StudentPayment::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div class="field"><label for="p-payer">اسم الدافع</label><input id="p-payer" name="payer_name" maxlength="255" value="{{ old('payer_name') }}" placeholder="ولي الأمر"></div>
            <div class="field"><label for="p-ref">رقم الحوالة/الإيصال</label><input id="p-ref" name="reference" maxlength="100"></div>
            <div class="field"><label for="p-note">ملاحظة</label><input id="p-note" name="note" maxlength="500"></div>
        </div>
        <div><button class="btn primary" type="submit">تسجيل الدفعة</button></div>
    </form>

    <form class="panel form" method="post" action="{{ route('admin.fees.charges.store', $student) }}">
        @csrf
        <h2>إضافة رسم أو خصم</h2>
        <div class="status-choices horiz">
            <label><input type="radio" name="kind" value="charge" checked> رسم مستحق</label>
            <label><input type="radio" name="kind" value="discount"> خصم</label>
        </div>
        <div class="po-grid">
            <div class="field"><label for="c-item">من بنود الرسوم (اختياري)</label><select id="c-item" name="fee_item_id"><option value="">—</option>@foreach($items as $it)<option value="{{ $it->id }}">{{ $it->name }} ({{ $M($it->amount) }})</option>@endforeach</select></div>
            <div class="field"><label for="c-desc">البيان</label><input id="c-desc" name="description" maxlength="255" placeholder="مثال: خصم إخوة / رسوم رحلة"></div>
            <div class="field"><label for="c-amount">المبلغ</label><input id="c-amount" type="number" name="amount" min="0.01" step="0.01" inputmode="decimal" placeholder="من البند إن تُرك فارغاً"></div>
            <div class="field"><label for="c-due">تاريخ الاستحقاق</label><input id="c-due" type="date" name="due_date"></div>
        </div>
        <div><button class="btn" type="submit">إضافة</button></div>
    </form>
</div>
@endperm

<section class="panel">
    <h2>كشف الحساب</h2>
    <div class="scroll"><table class="ledger-table">
        <thead><tr><th>التاريخ</th><th>البيان</th><th class="num">مدين (رسوم)</th><th class="num">دائن (خصم/دفعة)</th><th class="num">الرصيد</th><th>بواسطة</th><th></th></tr></thead>
        <tbody>
        @forelse($st['rows'] as $l)
            <tr>
                <td class="tnum">{{ $l['date']->format('Y/m/d') }}</td>
                <td>@if($l['type'] === 'discount')<span class="pill info">خصم</span> @elseif($l['type'] === 'payment')<span class="pill done">دفعة</span> @endif{{ $l['text'] }}</td>
                <td class="num">{{ $l['debit'] ? $M($l['debit']) : '' }}</td>
                <td class="num credit">{{ $l['credit'] ? $M($l['credit']) : '' }}</td>
                <td class="num"><b>{{ $M($l['balance']) }}</b></td>
                <td class="muted small">{{ $l['by'] ?? '—' }}</td>
                <td class="inline" style="flex-wrap:nowrap;justify-content:flex-end">
                    @if($l['type'] === 'payment')<a class="btn sm" target="_blank" href="{{ route('admin.fees.receipt', $l['model']) }}">🖨 سند</a>@endif
                    @perm('fees', 'edit')
                        <form method="post" action="{{ $l['type'] === 'payment' ? route('admin.fees.payments.destroy', $l['model']) : route('admin.fees.charges.destroy', $l['model']) }}" onsubmit="return confirm('{{ $l['type'] === 'payment' ? 'إلغاء سند القبض هذا؟' : 'حذف هذا البند من حساب الطالب؟' }}')">@csrf @method('delete')<button class="linkbtn danger-link" type="submit">حذف</button></form>
                    @endperm
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="c muted">لا توجد حركات على حساب الطالب.</td></tr>
        @endforelse
        </tbody>
        @if(count($st['rows']))<tfoot><tr><td colspan="2">الإجمالي</td><td class="num">{{ $M($st['debit']) }}</td><td class="num">{{ $M($st['credit']) }}</td><td class="num">{{ $M($st['balance']) }}</td><td colspan="2"></td></tr></tfoot>@endif
    </table></div>
</section>
@endsection
