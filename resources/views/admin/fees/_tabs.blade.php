<nav class="subnav" aria-label="أقسام رسوم الطلاب">
    <span class="subnav-title">رسوم الطلاب</span>
    <a href="{{ route('admin.fees.index') }}" @class(['on' => request()->routeIs('admin.fees.index', 'admin.fees.student')])>الطلاب والأرصدة</a>
    <a href="{{ route('admin.fees.payments') }}" @class(['on' => request()->routeIs('admin.fees.payments')])>المقبوضات</a>
    <a href="{{ route('admin.fees.items') }}" @class(['on' => request()->routeIs('admin.fees.items')])>بنود الرسوم</a>
</nav>
