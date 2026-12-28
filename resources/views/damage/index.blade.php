@extends('layouts.app')@section('title','التلف والإهلاك')@section('content')
<div class="row"><div><h1>التلف والإهلاك</h1>
<p class="sub">التالف/المفقود يُسجَّل عند إرجاع إعارة نشطة بحالته؛ والإعدام قرار إهلاك نهائي يُحسَم فيه مصير المستحق المرتبط.</p></div>
<div style="flex:0"><button class="btn ghost" onclick="window.print()">طباعة</button></div></div>
<div>@foreach(['damage'=>'تالف ومفقود','writeoff'=>'إهلاك من المخزون','overdue'=>'متأخرات حالية'] as $k=>$v)
<a class="chip {{ $tab===$k?'active':'' }}" href="{{ route('damage.index',['tab'=>$k]) }}">{{ $v }} ({{ $counts[$k] }})</a>@endforeach</div>
<form method="get" class="row"><input type="hidden" name="tab" value="{{ $tab }}">
<div><input name="q" value="{{ request('q') }}" placeholder="بحث باسم الطالب أو عنوان الكتاب…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
@php($canSeeBorrower=$staff||auth()->user()->hasPermission('loans.manage'))
@if($tab==='damage')
<div class="card tbl-wrap"><table style="min-width:900px"><tr><th>الطالب</th><th>الكتاب</th><th>الحالة</th><th>التاريخ</th>
<th>المستحق</th><th>المعالجة</th><th>إجراءات</th></tr>
@forelse($damages as $d)<tr><td>{{ $canSeeBorrower ? ($d->user?->name ?? '—') : '—' }}</td>
<td style="white-space:normal">{{ $d->title?->title }}<br><span class="muted mono" dir="ltr">النسخة: {{ $d->copy?->barcode }}</span></td>
<td><span class="badge {{ $d->kind==='damaged'?'b-red':'b-slate' }}">{{ $d->kind==='damaged'?'تالف':'مفقود' }}</span></td>
<td>{{ $d->created_at->toDateString() }}</td>
<td>@if($d->due){{ number_format($d->due->amount) }} ريال — {{ $d->due->statusLabel() }}@else—@endif</td>
<td><span class="badge {{ ['processing'=>'b-amber','repaired'=>'b-violet','restored'=>'b-green','written_off'=>'b-slate'][$d->status] }}">
{{ \App\Models\DamageRecord::STATUSES[$d->status] }}</span></td>
<td>@if($staff)
@if($d->due&&$d->due->status==='open')
<form method="post" action="{{ route('damage.settle_due',$d) }}" style="display:inline">@csrf
<input type="hidden" name="mode" value="collect"><button class="btn small green">تحصيل</button></form>
<form method="post" action="{{ route('damage.settle_due',$d) }}" style="display:inline" onsubmit="return confirm('إسقاط المستحق؟')">@csrf
<input type="hidden" name="mode" value="waive"><button class="btn small ghost">إسقاط</button></form>@endif
@if($d->status==='processing'&&$d->kind==='damaged')
<form method="post" action="{{ route('damage.repair',$d) }}" style="display:inline">@csrf<button class="btn small violet">تمت الإصلاح</button></form>@endif
@if(in_array($d->status,['processing','repaired']))
<form method="post" action="{{ route('damage.restore',$d) }}" style="display:inline">@csrf<button class="btn small sky">إعادة إلى المتاح</button></form>
<a class="btn small darkred" href="{{ route('damage.writeoff_form',$d) }}" data-modal>إعدام النسخة</a>@endif
@else عرض فقط @endif</td></tr>
@empty<tr><td colspan="7">لا سجلات تلف/فقد.</td></tr>@endforelse</table>{{ $damages->links() }}</div>
@elseif($tab==='writeoff')
<div class="note-box">الإعدام نهائي: النسخة تخرج من المخزون القابل للإعارة ويبقى سجل القرار قابلًا للتدقيق.</div>
<div class="card tbl-wrap"><table style="min-width:980px"><tr><th>الكتاب</th><th>النسخة المُعدَمة</th><th>حالتها قبل الإعدام</th>
<th>تاريخ الإعدام</th><th>سبب الإعدام</th><th>قرّر الإعدام</th><th>المستحق المرتبط</th></tr>
@forelse($writeOffs as $wo)<tr><td style="white-space:normal">{{ $wo->title_label }}</td>
<td class="mono" dir="ltr">{{ $wo->copy?->barcode ?? $wo->copies_count.' نسخة — سجل سابق قبل ربط النسخ' }}</td>
<td>{{ $wo->previous_status }}</td><td>{{ $wo->created_at->toDateString() }}</td>
<td style="white-space:normal">{{ $wo->reason }}@if($wo->detail)<br><span class="muted">{{ $wo->detail }}</span>@endif</td>
<td>{{ $wo->decider?->name }}</td>
<td>@if($wo->due){{ number_format($wo->due->amount) }} ريال — قرار الإعدام: {{ \App\Models\WriteOff::FATES[$wo->dues_fate]??'—' }}
· الآن: {{ $wo->due->statusLabel() }}@else—@endif</td></tr>
@empty<tr><td colspan="7">لا إهلاكات.</td></tr>@endforelse</table>{{ $writeOffs->links() }}</div>
@else
<div class="card tbl-wrap"><table style="min-width:760px"><tr><th>الطالب</th><th>الكتاب</th><th>موعد الإرجاع</th><th>أيام التأخير</th><th>مستحق التأخير المتوقع</th></tr>
@forelse($overdue as $l)<tr><td>{{ $canSeeBorrower ? ($l->user?->name ?? '—') : '—' }}</td><td style="white-space:normal">{{ $l->title?->title }}</td>
<td>{{ $l->due_at?->toDateString() }}</td><td><span class="badge b-red">{{ $l->effectiveOverdueDays() }} يومًا</span></td>
<td>{{ number_format($l->accruedFine()) }} ريال</td></tr>
@empty<tr><td colspan="5">لا متأخرات حالية.</td></tr>@endforelse</table></div>
@endif
@endsection
