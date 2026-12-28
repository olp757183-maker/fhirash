@extends('layouts.app')@section('title','الحقول المخصصة — الكتب')@section('content')
<div class="card"><h1>الحقول المخصصة — نموذج الكتاب</h1>
<p class="sub">مرونة المؤسسة: الحقل الجديد يظهر فورًا في نموذج الكتاب وعمود الجدول والتفاصيل.</p>
@forelse($fields as $f)<div class="drow"><span><strong>{{ $f->label }}</strong> — {{ ['text'=>'نص','number'=>'رقم','date'=>'تاريخ','select'=>'قائمة'][$f->type]??$f->type }}
@if($f->required) · إلزامي @endif @if($f->options) · {{ implode('، ',$f->options) }} @endif</span>
<form method="post" action="{{ route('books.fields.destroy',$f) }}" onsubmit="return confirm('تعطيل هذا الحقل؟')">@csrf @method('DELETE')
<button class="btn small danger">تعطيل</button></form></div>
@empty<p class="muted">لا توجد حقول مخصصة بعد.</p>@endforelse
<h2>إضافة حقل</h2><form method="post" action="{{ route('books.fields.store') }}">@csrf<div class="grid2">
<div><label>اسم الحقل *</label><input name="label" required placeholder="مثال: عدد المجلدات"></div>
<div><label>نوع الحقل</label><select name="type"><option value="text">نص</option><option value="number">رقم</option>
<option value="date">تاريخ</option><option value="select">قائمة</option></select></div>
<div><label>خيارات القائمة (عند نوع قائمة)</label><input name="options" placeholder="شراء, إهداء, تبادل"></div>
<div><label style="font-weight:400"><input type="checkbox" name="required" value="1" style="width:auto"> حقل إلزامي</label></div>
</div><p><button class="btn">إضافة الحقل</button> <a class="btn ghost" href="{{ route('books.index') }}">رجوع للكتب</a></p></form></div>
@endsection
