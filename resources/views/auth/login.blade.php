@extends('layouts.app')@section('title','تسجيل الدخول')@section('content')
<div style="background:radial-gradient(60rem 30rem at 50% -10%,rgba(51,193,255,.22),transparent 60%),linear-gradient(var(--brand900),var(--brand800),var(--brand950));
border-radius:1rem;padding:2rem 1rem;text-align:center;color:#fff">
<div class="logo-badge" style="width:6.5rem;height:6.5rem;border-radius:1.25rem;font-size:3rem;margin:auto">ف</div>
<div style="font-size:1.875rem;font-weight:900">فهرستك</div>
<div>نظام إدارة المكتبات — {{ \App\Models\Setting::institutionName() }}</div>
<div style="letter-spacing:.35em;color:var(--acc400)" dir="ltr">FIHRISTAK</div>
<div class="card" style="max-width:28rem;margin:1.5rem auto;text-align:right;color:var(--text)"><h1>تسجيل الدخول</h1>
<p class="muted">الدخول بالبريد الإلكتروني وكلمة المرور الحقيقيين. لا يوجد تسجيل ذاتي؛ تُنشأ الحسابات من إدارة المكتبة.</p>
<form method="post" action="{{ route('login') }}">@csrf
<label>البريد الإلكتروني</label><input type="email" name="email" value="{{ old('email') }}" required autofocus dir="ltr" placeholder="name@example.com">
<label>كلمة المرور</label><input type="password" name="password" required dir="ltr" placeholder="••••••••">
<label style="font-weight:400"><input type="checkbox" name="remember" style="width:auto"> تذكّرني</label>
<button class="btn acc" style="width:100%">دخول</button></form></div>
<div style="font-size:.875rem">فريق برمجيشن برو — للتواصل: <span dir="ltr">+967 771 403 892</span></div>
</div>@endsection
