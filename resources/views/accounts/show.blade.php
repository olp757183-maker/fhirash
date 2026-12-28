@extends('layouts.app')@section('title',$user->name)@section('content')
<div class="card"><h1>{{ $user->name }} <span class="badge">{{ $user->typeLabel() }}</span></h1>
<table>
@if(auth()->user()->canSeeContact()||auth()->id()===$user->id)
<tr><th>البريد</th><td dir="ltr">{{ $user->email }}</td></tr>
<tr><th>الهاتف</th><td dir="ltr">{{ $user->phone }}</td></tr>
@endif
@if($user->academic_number)<tr><th>الرقم الأكاديمي</th><td>{{ $user->academic_number }}</td></tr>@endif
@if($user->department)<tr><th>القسم</th><td>{{ $user->department }}</td></tr>@endif
@if($user->specialization)<tr><th>التخصص</th><td>{{ $user->specialization }}</td></tr>@endif
<tr><th>الحالة</th><td>{{ $user->status==='active'?'نشط':'معطّل' }}</td></tr>
<tr><th>أنشأه</th><td>{{ $user->creator?->name ?? '—' }}</td></tr>
<tr><th>آخر دخول</th><td>{{ $user->last_login_at?->format('Y-m-d H:i') ?? 'لم يدخل بعد' }}</td></tr>
@foreach($user->customFieldValues as $v)@if($v->field)<tr><th>{{ $v->field->label }}</th><td>{{ $v->value }}</td></tr>@endif @endforeach
</table>
<div class="row" style="margin-top:16px">
@can('resetPassword',$user)<form method="post" action="{{ route('accounts.reset_password',$user) }}">@csrf<button class="btn secondary">إعادة تعيين كلمة المرور</button></form>@endcan
@can('disable',$user)
@if($user->status==='active')<form method="post" action="{{ route('accounts.disable',$user) }}">@csrf<button class="btn danger">تعطيل الحساب</button></form>
@else<form method="post" action="{{ route('accounts.enable',$user) }}">@csrf<button class="btn">تفعيل الحساب</button></form>@endif
@endcan
@can('delete',$user)<form method="post" action="{{ route('accounts.destroy',$user) }}" onsubmit="return confirm('حذف حساب لم يُستخدم أبدًا؟')">@csrf @method('DELETE')<button class="btn danger">حذف (غير مستخدم فقط)</button></form>@endcan
</div></div>@endsection
