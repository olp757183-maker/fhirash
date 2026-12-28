@extends('layouts.app')@section('title','لوحة التحكم')@section('content')
<div class="row"><div><h1>لوحة التحكم</h1><p class="sub">{{ \App\Models\Setting::institutionName() }} — المكتبة المركزية.
سياسة الطالب: {{ $studentPolicy?->loan_days }} يومًا، حد {{ $studentPolicy?->max_books }} كتب (السياسات تختلف بحسب نوع العضو).</p></div>
<div style="flex:0"><a class="btn ghost" href="{{ route('dashboard') }}">تحديث</a></div></div>
<div class="grid seven">
@foreach($cards as $c)<a class="stat-card" href="{{ route($c['route']) }}"><span class="stat-ic acc-{{ $c['accent'] }}">●</span>
<span><span class="stat">{{ $c['value'] }}</span><br><span style="font-weight:600;font-size:.875rem">{{ $c['label'] }}</span>
<br><span class="muted">{{ $c['hint'] }}</span></span></a>@endforeach
</div>
<div class="card" style="margin-top:1rem"><h2>اختصارات سريعة</h2><div class="grid four">
<a class="btn" href="{{ route('books.create') }}">إضافة كتاب</a>
<a class="btn secondary" href="{{ route('accounts.create',['user_type'=>'student']) }}">إضافة طالب</a>
<a class="btn secondary" href="{{ route('reports.index') }}">التقارير</a>
<a class="btn secondary" href="{{ route('inventory.index') }}">المخزون</a>
</div></div>
<div class="note-box">كل الوحدات مفعّلة ومربوطة بقاعدة البيانات: الكتب والكليات / الأقسام وقوائم الاستناد والمخزون وجرد الرفوف والاستعارات
والتلف والإهلاك والمستحقات والمفقودات والمكتبة الإلكترونية والتقارير وسجل النشاط والإعدادات.
جرّب تغيير سياسة الإعارة من الإعدادات — تسري على الإعارات الجديدة فقط.</div>
<div class="card"><h2>الحسابات حسب النوع</h2><p>
@foreach(\App\Models\User::TYPES as $k=>$label)<span class="badge">{{ $label }}: {{ $counts[$k]??0 }}</span> @endforeach
<span class="badge b-red">معطّلة: {{ $disabled }}</span> <span class="badge b-amber">موقوفون: {{ $suspended }}</span></p></div>
@endsection
