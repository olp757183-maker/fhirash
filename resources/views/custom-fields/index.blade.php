@extends('layouts.app')@section('title','الحقول المخصصة')@section('content')
<div class="card"><h1>الحقول المخصصة حسب نوع المستخدم</h1>
<table><tr><th>النوع</th><th>الحقل</th><th>المفتاح</th><th>نوع الإدخال</th><th>إلزامي</th></tr>
@foreach($fields as $f)<tr><td>{{ \App\Models\User::TYPES[$f->user_type]??$f->user_type }}</td><td>{{ $f->label }}</td><td dir="ltr">{{ $f->key }}</td><td>{{ $f->type }}</td><td>{{ $f->required?'نعم':'لا' }}</td></tr>@endforeach</table></div>
<div class="card"><h2>إضافة حقل</h2><form method="post" action="{{ route('custom_fields.store') }}">@csrf
<label>نوع المستخدم</label><select name="user_type">@foreach(\App\Models\User::TYPES as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
<label>اسم الحقل</label><input name="label" required>
<label>المفتاح (إنجليزي صغير)</label><input name="key" required dir="ltr" pattern="[a-z][a-z0-9_]*">
<label>نوع الإدخال</label><select name="type"><option value="text">نص</option><option value="number">رقم</option><option value="date">تاريخ</option><option value="select">قائمة</option><option value="boolean">نعم/لا</option><option value="email">بريد</option></select>
<label>خيارات القائمة (مفصولة بفواصل)</label><input name="options">
<label style="font-weight:400"><input type="checkbox" name="required" value="1" style="width:auto"> إلزامي</label>
<button class="btn">إضافة الحقل</button></form></div>@endsection
