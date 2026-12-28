@extends('layouts.app')@section('title','استعاراتي')@section('content')
<div class="row"><div><h1>استعاراتي</h1>
<p class="sub">سياستك: {{ $policy->loan_days }} يومًا، حد {{ $policy->max_books }} كتب، تجديدات {{ $policy->renewals }}.</p></div>
<div style="flex:0"><a class="btn secondary" href="{{ route('catalogue.index') }}">تصفح الكتب</a></div></div>
@if($member->isSuspended())<div class="alert errors">عضويتك موقوفة: {{ $member->suspension_reason }}</div>@endif
@forelse($requests as $r)<div class="card"><div class="row"><span class="cover">{{ mb_substr($r->title?->title??'؟',0,2) }}</span>
<div><strong>{{ $r->title?->title }}</strong><br><span class="muted">طلب: {{ $r->created_at->toDateString() }}
· النسخة: {{ $r->copy?->barcode ?? 'تُحدّد عند الاستلام' }}</span></div>
<span class="badge {{ ['pending'=>'b-amber','approved'=>'b-violet','rejected'=>'b-slate','cancelled'=>'b-slate','fulfilled'=>'b-green'][$r->status]??'' }}">
{{ ['pending'=>'انتظار','approved'=>'موافق — بانتظار حضورك للاستلام','rejected'=>'مرفوضة','cancelled'=>'ملغاة','fulfilled'=>'مُسلّمة'][$r->status]??$r->status }}</span>
@if($r->ticket_number)<span class="badge mono" dir="ltr">{{ $r->ticket_number }}</span>@endif
</div>@if($r->cancelled_reason)<p class="muted">{{ $r->cancelled_reason }}</p>@endif</div>@empty @endforelse
@forelse($loans as $l)<div class="card"><div class="row"><span class="cover">{{ mb_substr($l->title?->title??'؟',0,2) }}</span>
<div><strong>{{ $l->title?->title }}</strong><br><span class="muted">استلام: {{ $l->loaned_at?->toDateString() }}
· إرجاع بحلول: {{ $l->due_at?->toDateString() }} · النسخة: {{ $l->copy?->barcode }}</span></div>
<span class="badge {{ $l->status==='active'?($l->isOverdue()?'b-red':'b-sky'):'b-green' }}">
{{ $l->status==='active'?($l->isOverdue()?'متأخرة '.$l->effectiveOverdueDays().' يومًا، غرامة '.$l->accruedFine():'نشطة'):'مرتجعة' }}</span>
<button class="btn small ghost" onclick="alert('التيكيت {{ $l->ticket_number }}\n{{ $l->title?->title }}\nالإرجاع بحلول {{ $l->due_at?->toDateString() }}\nأظهره عند مكتب الاستعارة.')">التيكيت {{ $l->ticket_number }}</button>
@if($l->status==='active')<form method="post" action="{{ route('loans.renew',$l) }}">@csrf
<button class="btn small sky">طلب تجديد</button></form>@endif
</div></div>@empty
@if($requests->isEmpty())<div class="card">لا استعارات بعد. <a class="btn" href="{{ route('catalogue.index') }}">تصفح الكتب</a></div>@endif
@endforelse
@endsection
