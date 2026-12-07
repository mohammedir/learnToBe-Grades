<!doctype html>
<html lang="ar" dir="rtl">
<head>@include('admin.fees._print-head')<title>سند قبض {{ $p->receipt_no }}</title>
<style>@page{size:A5 landscape;margin:10mm}</style></head>
<body>
@php($M = fn ($v) => \App\Support\Money::fmt($v))
<div class="bar"><b>سند قبض</b><span style="flex:1"></span><button onclick="window.print()">طباعة</button></div>
<div class="sheet">
    <div class="head"><img src="{{ asset('images/logo.png') }}" alt=""><div><b>مدرسة تعلم لتكون الخاصة</b><small>الشؤون المالية</small></div><div class="no" dir="ltr">{{ $p->receipt_no }}<br><small>{{ $p->paid_at->format('Y/m/d') }}</small></div></div>
    <h1>سند قبض</h1>
    <table>
        <tr><th style="width:30%">استلمنا من</th><td>{{ $p->payer_name ?: 'ولي أمر الطالب/ة' }}</td></tr>
        <tr><th>عن الطالب/ة</th><td><b>{{ $p->student->name }}</b> — {{ $p->student->section?->full_name }}</td></tr>
        <tr class="big"><th>المبلغ</th><td class="num">{{ $M($p->amount) }}</td></tr>
        <tr><th>طريقة الدفع</th><td>{{ $p->method_label }}@if($p->reference) — {{ $p->reference }}@endif</td></tr>
        @if($p->note)<tr><th>ملاحظة</th><td>{{ $p->note }}</td></tr>@endif
        <tr><th>المتبقي على الطالب بعد هذه الدفعة</th><td class="num">{{ $M(max(0, $balance)) }}</td></tr>
    </table>
    <div class="sign"><div>المستلم: {{ $p->recorder?->name }}</div><div>الختم</div></div>
    <div class="foot">طُبع في {{ now()->format('Y/m/d H:i') }}</div>
</div>
</body>
</html>
