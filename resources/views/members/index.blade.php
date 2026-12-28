@extends('layouts.app')@section('title','المستخدمون')@section('content')
<div class="row"><div><h1>المستخدمون</h1>
<p class="sub">الطلاب والدكاترة والأمناء — {{ $members->total() }} مستخدمًا ظاهرًا. كل المستخدمين أعضاء؛ العضوية مفتوحة حتى التعطيل اليدوي.</p></div>
<div style="flex:0;display:flex;gap:.5rem"><a class="btn" href="{{ route('accounts.create',['user_type'=>'student']) }}" data-modal>إضافة طالب</a>
<a class="btn ghost" href="{{ route('accounts.create',['user_type'=>'doctor']) }}" data-modal>إضافة دكتور</a></div></div>
@if($summary)<div class="alert warn">{{ $summary }}</div>@endif
<div><a class="chip {{ !request('user_type')&&!request('suspended')?'active':'' }}" href="{{ route('members.index') }}">الكل</a>
@foreach(['student'=>'الطلاب','doctor'=>'الدكاترة','librarian'=>'الأمناء'] as $k=>$v)
<a class="chip {{ request('user_type')===$k?'active':'' }}" href="{{ route('members.index',['user_type'=>$k]) }}">{{ $v }}</a>@endforeach
<a class="chip {{ request('suspended')?'active':'' }}" href="{{ route('members.index',['suspended'=>1]) }}">الموقوفون</a></div>
<form method="get" class="card row">
<div><label>بحث</label><input name="q" value="{{ request('q') }}" placeholder="بحث بالاسم أو البريد أو رقم طالب…"></div>
<div><label>حامل السياسة</label><select name="holder"><option value="">الكل</option>
<option value="student" @selected(request('holder')==='student')>طالب</option>
<option value="doctor" @selected(request('holder')==='doctor')>دكتور</option>
<option value="staff" @selected(request('holder')==='staff')>موظف</option></select></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
<div class="card tbl-wrap"><table style="min-width:820px"><tr><th>الاسم</th>
@if(auth()->user()->canSeeContact())<th>البريد</th><th>الهاتف</th>@endif
<th>رقم طالب</th><th>الاستعارات</th><th>مستحقات</th><th>الحالة</th><th>تاريخ الإضافة</th><th>إجراءات</th></tr>
@foreach($members as $m)<tr><td><a href="{{ route('members.show',$m) }}"><strong>{{ $m->name }}</strong></a>
<br><span class="muted">{{ $m->typeLabel() }}@if($m->specialization) — {{ $m->specialization }}@endif</span></td>
@if(auth()->user()->canSeeContact())<td dir="ltr">{{ $m->email }}</td><td dir="ltr">{{ $m->phone }}</td>@endif
<td>{{ $m->academic_number ?? '—' }}</td>
<td>{{ $m->activeLoansCount() }} / {{ $m->policy()->max_books }}
<span class="muted">{{ $m->activeLoansCount()===0?'— لا توجد':($m->loans()->active()->get()->contains(fn($l)=>$l->isOverdue())?'— متأخرات':'— نشطة') }}</span></td>
<td>{{ number_format($m->totalOwed()) }}</td>
<td>@if($m->status!=='active')<span class="badge b-red">محظور/معطّل</span>
@elseif($m->isSuspended())<span class="badge b-amber">موقوف: {{ $m->suspension_reason }}</span>
@else<span class="badge b-green">نشط</span>@endif</td>
<td>{{ $m->created_at->toDateString() }}</td>
<td><a class="btn small secondary" href="{{ route('members.show',$m) }}" data-modal>عرض</a></td></tr>@endforeach
</table>{{ $members->links() }}</div>
@endsection
