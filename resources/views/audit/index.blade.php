@extends('layouts.app')@section('title','سجل النشاط')@section('content')
<h1>سجل النشاط</h1><p class="sub">سجل تدقيق حي لكل الأفعال الحساسة.</p>
<form method="get" class="card row">
<div><label>بحث</label><input name="q" value="{{ request('q') }}" placeholder="بحث في السجل…"></div>
<div><label>نوع الإجراء</label><select name="action"><option value="">كل أنواع الإجراءات</option>
@foreach($actions as $a)<option @selected(request('action')===$a)>{{ $a }}</option>@endforeach</select></div>
<div><label>المستخدم</label><select name="actor_id"><option value="">كل المستخدمين</option>
@foreach($actors as $a)<option value="{{ $a->id }}" @selected(request('actor_id')==$a->id)>{{ $a->name }}</option>@endforeach</select></div>
<div style="flex:0"><button class="btn secondary">بحث</button>
<span class="badge b-sky">{{ $logs->total() }} سجلًا</span></div></form>
<div class="card">
@forelse($logs as $l)<div class="drow"><span><span class="badge b-sky">●</span>
<strong>{{ $l->actor?->name ?? 'النظام' }}</strong> — <span dir="ltr">{{ $l->action }}</span>
@if($l->details)<br><span class="muted">{{ json_encode($l->details,JSON_UNESCAPED_UNICODE) }}</span>@endif</span>
<span class="muted">{{ $l->actor?->typeLabel() }} • {{ $l->created_at->format('Y-m-d — H:i') }}</span></div>
@empty<p class="muted">لا سجلات مطابقة.</p>@endforelse
{{ $logs->links() }}
<p class="muted">شاشة للعرض فقط — سجلات التدقيق لا تُعدّل ولا تُحذف من الواجهة.</p></div>
@endsection
