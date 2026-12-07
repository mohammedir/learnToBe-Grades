<!doctype html>
<html lang="ar" dir="rtl">
<head>@include('admin.fees._print-head')<title>كشف حساب {{ $student->name }}</title>
<style>@page{size:A4;margin:12mm}</style></head>
<body>
@php($M = fn ($v) => \App\Support\Money::fmt($v))
<div class="bar"><b>كشف حساب رسوم</b><span style="flex:1"></span><button onclick="window.print()">طباعة</button></div>
<div class="sheet">
    <div class="head"><img src="{{ asset('images/logo.png') }}" alt=""><div><b>مدرسة تعلم لتكون الخاصة</b><small>كشف حساب رسوم طالب</small></div><div class="no">{{ now()->format('Y/m/d') }}</div></div>
    <h1>{{ $student->name }}</h1>
    <p style="text-align:center;margin-top:-4px">{{ $student->section?->full_name }}@if($student->national_id) · <span dir="ltr">{{ $student->national_id }}</span>@endif</p>
    <table>
        <thead><tr><th>التاريخ</th><th>البيان</th><th>مدين</th><th>دائن</th><th>الرصيد</th></tr></thead>
        <tbody>
        @foreach($st['rows'] as $l)
            <tr><td class="num">{{ $l['date']->format('Y/m/d') }}</td><td>{{ $l['type'] === 'discount' ? 'خصم: ' : '' }}{{ $l['text'] }}</td><td class="num">{{ $l['debit'] ? $M($l['debit']) : '' }}</td><td class="num">{{ $l['credit'] ? $M($l['credit']) : '' }}</td><td class="num">{{ $M($l['balance']) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot>
            <tr><th colspan="2">الإجمالي</th><th class="num">{{ $M($st['debit']) }}</th><th class="num">{{ $M($st['credit']) }}</th><th class="num">{{ $M($st['balance']) }}</th></tr>
        </tfoot>
    </table>
    <table style="margin-top:12px">
        <tr class="big"><th style="width:40%">{{ $st['balance'] < 0 ? 'رصيد زائد للطالب' : 'المتبقي على الطالب' }}</th><td class="num">{{ $M(abs($st['balance'])) }}</td></tr>
    </table>
    <div class="sign"><div>المحاسب</div><div>الختم</div></div>
</div>
</body>
</html>
