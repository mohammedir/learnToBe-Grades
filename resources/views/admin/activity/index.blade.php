@extends('layouts.app')
@section('title', 'سجل الحركات')
@section('module', 'activity')
@section('content')
@php($A = \App\Models\ActivityLog::ACTIONS)
@php($roles = ['admin' => 'مدير', 'staff' => 'موظف', 'teacher' => 'مدرس', 'student' => 'طالب', 'supplier' => 'مطبعة'])
<div class="page-head">
    <div><h1>سجل الحركات</h1><div class="sub">كل إضافة أو تعديل أو حذف أو دخول أو تصدير على النظام، ومن أي حساب ومتى. يُحذف تلقائياً ما مضى عليه أكثر من {{ \App\Models\ActivityLog::KEEP_DAYS }} أيام حتى لا يثقل النظام.</div></div>
</div>
<div class="stats">
    <div class="stat"><b>{{ number_format($today) }}</b><span>حركة اليوم</span></div>
    <div class="stat"><b>{{ number_format($total) }}</b><span>{{ array_filter($f) ? 'نتيجة التصفية' : 'حركة محفوظة' }}</span></div>
    <div class="stat"><b>{{ $oldest ? \Illuminate\Support\Carbon::parse($oldest)->format('m/d') : '—' }}</b><span>أقدم حركة محفوظة</span></div>
</div>

<form class="panel filter-panel compact" method="get">
    <div class="filter-row">
        <input type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="🔍 بحث: اسم طالب، مادة، …" aria-label="بحث">
        <select name="actor" aria-label="الحساب"><option value="">كل الحسابات</option>
            @foreach($actors as $a)<option value="{{ $a->actor_type }}:{{ $a->actor_id }}" @selected(($f['actor'] ?? '') === $a->actor_type.':'.$a->actor_id)>{{ $a->actor_name }}{{ $a->actor_type === 'student' ? ' (طالب)' : '' }}</option>@endforeach
        </select>
        <select name="action" aria-label="نوع الحركة"><option value="">كل الحركات</option>@foreach($A as $k => [$l])<option value="{{ $k }}" @selected(($f['action'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="type" aria-label="البيانات"><option value="">كل البيانات</option>@foreach($types as $t)<option value="{{ $t }}" @selected(($f['type'] ?? '') === $t)>{{ \App\Support\ActivityLogger::MODELS[$t] ?? $t }}</option>@endforeach</select>
        <input type="date" name="date" value="{{ $f['date'] ?? '' }}" max="{{ now()->toDateString() }}" aria-label="اليوم">
        <button class="btn" type="submit">تصفية</button>
        @if(array_filter($f))<a class="btn sm" href="{{ route('admin.activity.index') }}">مسح</a>@endif
    </div>
</form>

<div class="scroll"><table class="log-table">
    <thead><tr><th>الوقت</th><th>الحساب</th><th class="c">الحركة</th><th>التفاصيل</th><th class="no-print">IP</th></tr></thead>
    <tbody>
    @forelse($logs as $l)
        <tr>
            <td class="tnum nowrap">{{ $l->created_at->format('Y/m/d') }}<div><b>{{ $l->created_at->format('H:i:s') }}</b></div></td>
            <td><b>{{ $l->actor_name ?? '—' }}</b>@if($l->actor_role)<div class="muted small">{{ $roles[$l->actor_role] ?? $l->actor_role }}</div>@endif</td>
            <td class="c"><span class="pill {{ $A[$l->action][1] ?? 'none' }}">{{ $A[$l->action][0] ?? $l->action }}</span></td>
            <td>
                {{ $l->description }}
                @if($l->changes)
                    <ul class="log-changes">@foreach($l->changes as $c)<li><b>{{ $c['f'] }}:</b> <span class="old">{{ $c['o'] }}</span> ← <span class="new">{{ $c['n'] }}</span></li>@endforeach</ul>
                @endif
            </td>
            <td class="muted small no-print" dir="ltr">{{ $l->ip }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="c muted">لا توجد حركات.</td></tr>
    @endforelse
    </tbody>
</table></div>
<div style="margin-top:12px">{{ $logs->links('partials.pager') }}</div>
@endsection
