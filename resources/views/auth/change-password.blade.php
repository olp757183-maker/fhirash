@extends('layouts.app')@section('title','تغيير كلمة المرور')@section('content')
<div class="card" style="max-width:460px;margin:auto"><h1>تغيير كلمة المرور</h1>
@if(auth()->user()->must_change_password)<p class="muted">هذه أول مرة تدخل بكلمة مؤقتة؛ يجب تغييرها قبل المتابعة.</p>@endif
<form method="post" action="{{ route('password.update') }}">@csrf
<label>كلمة المرور الحالية</label><input type="password" name="current_password" required dir="ltr">
<label>كلمة المرور الجديدة (10 أحرف على الأقل)</label><input type="password" name="password" required dir="ltr">
<label>تأكيد كلمة المرور الجديدة</label><input type="password" name="password_confirmation" required dir="ltr">
<button class="btn" style="width:100%">حفظ</button></form></div>@endsection
