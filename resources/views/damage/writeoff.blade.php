@extends('layouts.app')@section('title','إعدام النسخة')@section('content')
<div class="card" style="max-width:40rem;margin:auto"><h1>إعدام النسخة — قرار إهلاك نهائي</h1>
<div class="drow"><span>الكتاب</span><strong>{{ $damage->title?->title }}</strong></div>
<div class="drow"><span>النسخة المُعدَمة</span><strong class="mono" dir="ltr">{{ $damage->copy?->barcode }}</strong></div>
<div class="drow"><span>حالتها الآن</span><strong>{{ $damage->copy?->statusLabel() }}</strong></div>
<div class="drow"><span>موقعها المسجل / الرف</span><strong>{{ $damage->copy?->shelf ?? $damage->title?->shelf }}</strong></div>
<div class="drow"><span>سُجّل التلف بتاريخ</span><strong>{{ $damage->created_at->toDateString() }}</strong></div>
<div class="drow"><span>المستعير المرتبط</span><strong>{{ $damage->user?->name }}</strong></div>
<form method="post" action="{{ route('damage.writeoff',$damage) }}">@csrf
<label>سبب الإعدام *</label><select name="reason" required><option value="">— اختر —</option>
@foreach(\App\Models\WriteOff::REASONS as $r)<option>{{ $r }}</option>@endforeach</select>
<label>تفاصيل القرار (إلزامية عند «أخرى»)</label><textarea name="detail"></textarea>
@if($damage->due&&$damage->due->status==='open')
<fieldset><legend>مصير المستحق المرتبط — يُحسَم في هذا القرار * ({{ number_format($damage->due->amount) }} ريال معلّق)</legend>
@foreach(\App\Models\WriteOff::FATES as $k=>$v)<label style="font-weight:400">
<input type="radio" name="dues_fate" value="{{ $k }}" style="width:auto" required> {{ $v }}</label>@endforeach</fieldset>
@elseif($damage->due)<div class="info-box">المستحق المرتبط محسوم سابقًا: {{ $damage->due->statusLabel() }}.</div>
@else<div class="info-box">لا مستحق مرتبط بهذا السجل.</div>@endif
<div class="alert errors">تحذير: قرار الإعدام نهائي؛ النسخة تصبح «مهلكة» ولا تعود للإعارة.</div>
<p><a class="btn ghost" href="{{ route('damage.index') }}">إلغاء</a>
<button class="btn darkred">تأكيد إعدام النسخة</button></p></form></div>
@endsection
