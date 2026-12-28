@extends('layouts.app')@section('title','الحسابات')@section('content')
<div class="card"><div class="row"><h1 style="flex:2">الحسابات</h1>
@if(auth()->user()->isSuperAdmin()||auth()->user()->hasPermission('accounts.create_student_doctor'))<a class="btn" href="{{ route('accounts.create') }}" data-modal>إنشاء حساب</a>@endif</div>
<form method="get" class="row"><div><label>بحث (اسم/بريد/هاتف/رقم أكاديمي)</label><input name="q" value="{{ request('q') }}"></div>
<div><label>النوع</label><select name="user_type"><option value="">الكل</option>@foreach(\App\Models\User::TYPES as $k=>$v)<option value="{{ $k }}" @selected(request('user_type')===$k)>{{ $v }}</option>@endforeach</select></div>
<button class="btn secondary">بحث</button></form>
<table><tr><th>الاسم</th>@if(auth()->user()->canSeeContact())<th>البريد</th>@endif<th>النوع</th>@if(auth()->user()->canSeeContact())<th>الهاتف</th>@endif<th>الحالة</th><th>أنشأه</th><th></th></tr>
@foreach($users as $u)<tr><td><a href="{{ route('accounts.show',$u) }}">{{ $u->name }}</a></td>@if(auth()->user()->canSeeContact())<td dir="ltr">{{ $u->email }}</td>@endif<td>{{ $u->typeLabel() }}</td>@if(auth()->user()->canSeeContact())<td dir="ltr">{{ $u->phone }}</td>@endif
<td>{{ $u->status==='active'?'نشط':'معطّل' }}</td><td>{{ $u->creator?->name ?? '—' }}</td>
<td><a class="btn small secondary" href="{{ route('accounts.show',$u) }}" data-modal>عرض</a></td></tr>@endforeach</table>
{{ $users->links() }}</div>@endsection
