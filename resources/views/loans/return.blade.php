@extends('layouts.app')@section('title','إرجاع كتاب')@section('content')
<div class="card" style="max-width:36rem;margin:auto"><h1>إرجاع كتاب</h1>
<div class="drow"><span>الكتاب</span><strong>{{ $loan->title?->title }}</strong></div>
<div class="drow"><span>المستفيد</span><strong>{{ $loan->user?->name }}</strong></div>
<div class="drow"><span>التيكيت</span><strong class="mono" dir="ltr">{{ $loan->ticket_number }}</strong></div>
<div class="drow"><span>النسخة</span><strong class="mono" dir="ltr">{{ $loan->copy?->barcode }}</strong></div>
<div class="drow"><span>موعد الإرجاع</span><strong>{{ $loan->due_at?->toDateString() }}</strong></div>
@if($loan->isOverdue())<div class="alert warn">متأخر {{ $loan->effectiveOverdueDays() }} يومًا — مستحق التأخير المتوقع {{ number_format($loan->accruedFine()) }} ريال.</div>@endif
<form method="post" action="{{ route('loans.return',$loan) }}">@csrf
<label>حالة الكتاب عند الإرجاع</label>
<div class="row">
<label style="font-weight:400"><input type="radio" name="condition" value="normal" checked style="width:auto"> جيد</label>
<label style="font-weight:400"><input type="radio" name="condition" value="damaged" style="width:auto"> تالف</label>
<label style="font-weight:400"><input type="radio" name="condition" value="lost" style="width:auto"> مفقود</label></div>
<p class="muted">عند تالف/مفقود يُنشأ سجل تلف ومستحق بسعر الاستبدال ({{ number_format($loan->title?->replacement_price??0) }} ريال) ما لم تدخل تقييمًا آخر.</p>
<label>تقييم التلف/الفقد (اختياري — الافتراضي سعر الاستبدال)</label><input type="number" name="damage_amount" min="0">
<label>ملاحظات</label><textarea name="notes"></textarea>
<p><a class="btn ghost" href="{{ route('loans.requests') }}">إلغاء</a> <button class="btn green">تأكيد الإرجاع</button></p>
</form></div>@endsection
