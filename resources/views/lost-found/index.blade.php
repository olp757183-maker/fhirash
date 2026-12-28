@extends('layouts.app')@section('title','المفقودات والموجودات')@section('content')
<div class="row"><div><h1>المفقودات والموجودات</h1>
<p class="sub">أغراض وُجدت داخل المكتبة بانتظار أصحابها.
@unless($staff)أنت في وضع الاطلاع والبحث فقط… التسليم يتم عند مكتب الاستقبال بعد التحقق.@endunless</p></div>
@if($staff)<div style="flex:0"><button type="button" class="btn" onclick="openInlineModal('addLostFoundModal')">تسجيل غرض موجود</button></div>@endif</div>
<div class="grid3">
<a class="stat-card" href="{{ route('lost_found.index') }}"><span><span class="stat">{{ $counts['total'] }}</span><br>إجمالي الأغراض المسجلة</span></a>
<a class="stat-card" href="{{ route('lost_found.index',['status'=>'waiting']) }}"><span><span class="stat">{{ $counts['waiting'] }}</span><br>بانتظار المالك</span></a>
<a class="stat-card" href="{{ route('lost_found.index',['status'=>'delivered']) }}"><span><span class="stat">{{ $counts['delivered'] }}</span><br>تم التسليم</span></a>
</div>
<form method="get" class="row"><div><input name="q" value="{{ request('q') }}" placeholder="بحث باسم الغرض أو وصفه أو مكان العثور عليه…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button> <a class="btn ghost" href="{{ route('lost_found.index') }}">مسح الفلاتر</a></div></form>
<div><a class="chip {{ !request('status')?'active':'' }}" href="{{ route('lost_found.index') }}">الكل ({{ $counts['total'] }})</a>
@foreach(\App\Models\LostFoundItem::STATUSES as $k=>$v)
<a class="chip {{ request('status')===$k?'active':'' }}" href="{{ route('lost_found.index',['status'=>$k]) }}">{{ $v }} ({{ $counts[$k] }})</a>@endforeach</div>
<div class="card tbl-wrap"><table style="min-width:920px"><tr><th>الغرض</th><th>الوصف</th><th>مكان العثور</th><th>تاريخ العثور</th>
<th>الحالة</th><th>@if($staff)المستلم / تاريخ التسليم@else تاريخ التسليم@endif</th>@if($staff)<th>ملاحظات</th><th>إجراءات</th>@endif</tr>
@forelse($items as $i)<tr><td><strong>{{ $i->name }}</strong></td><td style="white-space:normal">{{ $i->description }}</td>
<td style="white-space:normal">{{ $i->found_place }}</td><td>{{ $i->found_at->toDateString() }}</td>
<td><span class="badge {{ ['waiting'=>'b-amber','delivered'=>'b-green','archived'=>'b-slate'][$i->status] }}">
{{ \App\Models\LostFoundItem::STATUSES[$i->status] }}</span></td>
<td>@if($staff){{ $i->recipient_name }}@if($i->delivered_at) — {{ $i->delivered_at->toDateString() }}@endif @else{{ $i->delivered_at?->toDateString() ?? '—' }}@endif</td>
@if($staff)<td style="white-space:normal">{{ $i->notes }}</td><td>
@if($i->status==='waiting')<details><summary class="btn small green">تسليم للمالك</summary>
<form method="post" action="{{ route('lost_found.deliver',$i) }}">@csrf
<p class="muted">تحقق من هوية المستلم ووصفه للغرض قبل التسليم.</p>
<label>اسم المستلم (المالك) *</label><input name="recipient_name" required>
<label>تاريخ التسليم *</label><input type="date" name="delivered_at" required value="{{ \App\Services\InstitutionClock::today()->toDateString() }}">
<button class="btn small green">تأكيد التسليم</button></form></details>
<form method="post" action="{{ route('lost_found.archive',$i) }}" onsubmit="return confirm('أرشفة الغرض؟')">@csrf
<button class="btn small ghost">أرشفة</button></form>
@elseif($i->status==='archived')
<form method="post" action="{{ route('lost_found.unarchive',$i) }}">@csrf<button class="btn small sky">إعادة للانتظار</button></form>
@else مُسلّم — لا إجراءات @endif</td>@endif</tr>
@empty<tr><td colspan="{{ $staff ? 8 : 6 }}">لا أغراض مطابقة.</td></tr>@endforelse</table>{{ $items->links() }}
<p class="muted">الخصوصية: بعض الأوصاف محجوبة جزئيًا حمايةً للمالك؛ التحقق الكامل عند مكتب الاستقبال.</p></div>
@if($staff)<div id="addLostFoundModal" class="app-modal-backdrop" onclick="if(event.target===this)closeInlineModal('addLostFoundModal')">
<div class="app-modal-window" style="max-width:44rem" role="dialog" aria-modal="true">
<div class="app-modal-bar"><span>تسجيل غرض موجود داخل المكتبة</span>
<button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeInlineModal('addLostFoundModal')">✕ إغلاق</button></div>
<div class="app-modal-body"><div class="card" id="add" style="margin-bottom:0">
<form method="post" action="{{ route('lost_found.store') }}">@csrf<div class="grid2">
<div><label>اسم الغرض *</label><input name="name" required placeholder="مثال: محفظة جلدية بنية"></div>
<div><label>مكان العثور *</label><input name="found_place" required placeholder="مثال: قاعة المطالعة — طاولة 12"></div>
<div><label>الوصف *</label><textarea name="description" required rows="3"></textarea></div>
<div><label>تاريخ العثور *</label><input type="date" name="found_at" required value="{{ \App\Services\InstitutionClock::today()->toDateString() }}"></div>
<div style="grid-column:1/-1"><label>ملاحظات</label><textarea name="notes" rows="2"></textarea></div></div>
<p style="margin-bottom:0"><button class="btn">تسجيل الغرض</button> <button type="button" class="btn ghost" onclick="closeInlineModal('addLostFoundModal')">إلغاء</button></p>
</form></div></div></div></div>@endif
@endsection
