@extends('layouts.app')@section('title','الأدوار المخصصة')@section('content')
<div class="card"><h1>الأدوار المخصصة</h1><p class="muted">إنشاء الأدوار لمدير النظام فقط، ولا يصل أي دور مخصص إلى وحدتي المسؤولين والإعدادات، ولا يتجاوز مستوى منشئه.</p>
<table><tr><th>الدور</th><th>المستوى</th><th>الصلاحيات</th><th>الحسابات</th><th>إجراءات</th></tr>
@foreach($roles as $r)<tr><td>{{ $r->name }}</td><td>{{ $r->level }}</td><td>{{ collect($r->permissions??[])->map(fn($p)=>\App\Models\Role::PERMISSIONS[$p]??$p)->implode('، ') }}</td><td>{{ $r->users_count }}</td><td><details><summary class="btn small secondary">تحرير</summary>
<form method="post" action="{{ route('roles.update',$r) }}">@csrf
<label>اسم الدور</label><input name="name" required value="{{ $r->name }}">
<label>المستوى</label><input type="number" name="level" min="0" max="99" required value="{{ $r->level }}">
@foreach(\App\Models\Role::PERMISSIONS as $k=>$v)<label style="font-weight:400"><input type="checkbox" name="permissions[]" value="{{ $k }}" style="width:auto" @checked(in_array($k,$r->permissions??[]))> {{ $v }}</label>@endforeach
<button class="btn small">حفظ التعديلات</button></form></details>
<form method="post" action="{{ route('roles.destroy',$r) }}" onsubmit="return confirm('حذف الدور؟')">@csrf @method('DELETE')
<button class="btn small danger">حذف</button></form></td></tr>@endforeach</table></div>
<div class="card"><h2>إنشاء دور مخصص</h2><form method="post" action="{{ route('roles.store') }}">@csrf
<label>اسم الدور</label><input name="name" required>
<label>المستوى (0–99)</label><input type="number" name="level" min="0" max="99" value="20" required>
<label>الصلاحيات</label>@foreach(\App\Models\Role::PERMISSIONS as $k=>$v)<label style="font-weight:400"><input type="checkbox" name="permissions[]" value="{{ $k }}" style="width:auto" @checked($k==='dashboard')> {{ $v }}</label>@endforeach
<label>قالب سياسة الإعارة (يُنسخ ويُحرَّر الآن ثم يستقل)</label>
<select name="policy_template"><option value="student">طالب (3/7 أيام/تجديد)</option><option value="doctor">دكتور (5/14/تجديدان)</option><option value="staff">موظف (5/14/تجديدان)</option></select>
<div class="row"><div><label>الحد الأقصى (0 = بلا إعارة)</label><input type="number" name="max_books" min="0"></div>
<div><label>أيام الإعارة</label><input type="number" name="loan_days" min="1"></div>
<div><label>التجديدات</label><input type="number" name="renewals" min="0"></div>
<div><label>أيام السماح</label><input type="number" name="grace_days" min="0"></div>
<div><label>الغرامة اليومية</label><input type="number" name="daily_fine" min="0"></div></div>
<p class="muted">اترك حقول السياسة فارغة لنسخ القالب كما هو. دور بلا أي وحدة مسموح: يرى الفهرس وملفه فقط.</p>
<button class="btn">إنشاء الدور</button></form></div>@endsection
