@extends('layouts.app')@section('title','المستحقات')@section('content')
<div class="row"><div><h1>المستحقات</h1>
<p class="sub">وحدة مالية مستقلة بسجل قابل للتدقيق: كل تسوية موثقة بالاسم والتاريخ، والعكس بقيد موثق لا حذف صامت.</p></div>
@if($staff)<div style="flex:0"><button type="button" class="btn" onclick="openInlineModal('addDueModal')">إضافة مستحق</button></div>@endif</div>
<div class="grid3">
<div class="card"><div class="stat" style="color:#b45309">{{ number_format($cards['open']) }}</div><div class="muted">المعلّق (ريال)</div></div>
<div class="card"><div class="stat" style="color:#047857">{{ number_format($cards['settled']) }}</div><div class="muted">المحصّل (ريال)</div></div>
<div class="card"><div class="stat">{{ number_format($cards['waived']) }}</div><div class="muted">المسقط (ريال) · محول لإصلاح: {{ number_format($cards['repair']) }}</div></div>
</div>
<form method="get" class="row">
<div><label>الحالة</label><select name="status"><option value="">كل الحالات</option>
@foreach(\App\Models\Due::STATUSES as $k=>$v)<option value="{{ $k }}" @selected(request('status')===$k)>{{ $v }}</option>@endforeach</select></div>
<div><label>النوع</label><select name="type"><option value="">كل الأنواع</option>
@foreach(['late'=>'تأخير','damage'=>'تلف','lost'=>'فقد','manual'=>'يدوي'] as $k=>$v)<option value="{{ $k }}" @selected(request('type')===$k)>{{ $v }}</option>@endforeach</select></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
<div class="card tbl-wrap"><table style="min-width:920px"><tr><th>المستفيد</th><th>الكتاب</th><th>النوع</th><th>المبلغ</th>
<th>الحالة</th><th>التاريخ</th><th>سجّله</th><th>سوّاه</th><th>إجراءات</th></tr>
@forelse($dues as $d)<tr><td>{{ $d->user?->name }}</td><td style="white-space:normal">{{ $d->title?->title ?? '—' }}</td>
<td>{{ \App\Models\Due::TYPES[$d->type]??$d->type }}</td><td>{{ number_format($d->amount) }}</td>
<td><span class="badge {{ ['open'=>'b-amber','settled'=>'b-green','waived'=>'b-slate','repair'=>'b-violet','reversed'=>'b-slate'][$d->status] }}">{{ $d->statusLabel() }}</span></td>
<td>{{ $d->created_at->toDateString() }}</td><td>{{ $d->creator?->name }}</td>
<td>{{ $d->settler?->name }}@if($d->settled_at) — {{ $d->settled_at->toDateString() }}@endif</td>
<td>@if($d->status==='open'&&$staff)
@foreach(['collect'=>['تحصيل','green'],'waive'=>['إسقاط','ghost'],'repair'=>['تحويل لإصلاح','violet']] as $mode=>[$label,$cls])
<form method="post" action="{{ route('dues.settle_mode',$d) }}" style="display:inline"
onsubmit="return confirm('{{ $label }} مستحق {{ number_format($d->amount) }} ريال؟ يوثَّق بالاسم والتاريخ.')">@csrf
<input type="hidden" name="mode" value="{{ $mode }}"><button class="btn small {{ $cls }}">{{ $label }}</button></form>@endforeach
@elseif($d->status==='open')عرض فقط@else مُسوّى @endif</td></tr>
@empty<tr><td colspan="9">لا مستحقات مطابقة.</td></tr>@endforelse</table>{{ $dues->links() }}</div>
@if($staff)<div id="addDueModal" class="app-modal-backdrop" onclick="if(event.target===this)closeInlineModal('addDueModal')">
<div class="app-modal-window" style="max-width:44rem" role="dialog" aria-modal="true">
<div class="app-modal-bar"><span>إضافة مستحق يدويًا</span>
<button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeInlineModal('addDueModal')">✕ إغلاق</button></div>
<div class="app-modal-body"><div class="card" id="add" style="margin-bottom:0">
<form method="post" action="{{ route('dues.screen_store') }}">@csrf<div class="grid2">
<div><label>المستفيد *</label><select name="user_id" required><option value="">— اختر —</option>
@foreach($members as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ $m->typeLabel() }})</option>@endforeach</select></div>
<div><label>الكتاب</label><select name="title_id"><option value="">— بلا كتاب —</option>
@foreach($titles as $t)<option value="{{ $t->id }}">{{ $t->title }}</option>@endforeach</select></div>
<div><label>نوع المستحق *</label><select name="type"><option value="late">تأخير</option><option value="damage">تلف</option>
<option value="lost">فقد</option><option value="manual">يدوي (بمبالغ السياسة)</option></select></div>
<div><label>المبلغ (ريال) *</label><input type="number" name="amount" min="1" required placeholder="مثال: 1500"></div>
<div style="grid-column:1/-1"><label>السبب</label><input name="reason"></div></div>
<p style="margin-bottom:0"><button class="btn">تسجيل المستحق</button> <button type="button" class="btn ghost" onclick="closeInlineModal('addDueModal')">إلغاء</button></p>
</form></div></div></div></div>@endif
@endsection
