@extends('layouts.app')@section('title','المخزون')@section('content')
<div class="row"><div><h1>المخزون</h1><p class="sub">أرقام حية محسوبة من سجلات النسخ نفسها.</p></div>
<div style="flex:0"><a class="btn ghost" href="{{ route('inventory.index') }}">تحديث</a>
<a class="btn" href="{{ route('inventory.export',request()->query()) }}">تصدير CSV</a></div></div>
<div class="grid four">
<div class="card"><div class="stat">{{ $total }}</div><div class="muted">إجمالي النسخ</div></div>
<div class="card"><div class="stat" style="color:#047857">{{ $byStatus['available']??0 }}</div><div class="muted">المتاحة على الرفوف</div></div>
<div class="card"><div class="stat" style="color:#0369a1">{{ $byStatus['loaned']??0 }}</div><div class="muted">المعارة حاليًا</div></div>
<div class="card"><div class="stat" style="color:#dc2626">{{ ($byStatus['damaged']??0)+($byStatus['lost']??0)+($byStatus['written_off']??0) }}</div><div class="muted">تالفة/مفقودة/مهلكة</div></div>
</div>
<p class="info-box">{{ $total }} نسخة =
@foreach(\App\Models\Copy::STATUSES as $k=>$v){{ $byStatus[$k]??0 }} {{ $v }}@if(!$loop->last) + @endif @endforeach</p>
<h2>القيم المالية (ريال)</h2><div class="grid four">
<div class="card"><div class="stat">{{ number_format($financial['purchase']) }}</div><div class="muted">قيمة الشراء الإجمالية</div></div>
<div class="card"><div class="stat">{{ number_format($financial['replacement']) }}</div><div class="muted">قيمة الاستبدال الإجمالية</div></div>
<div class="card"><div class="stat" style="color:#dc2626">{{ number_format($financial['damage_due']) }}</div><div class="muted">مستحقات التلف والفقد المعلّقة</div></div>
<div class="card"><div class="stat" style="color:#b45309">{{ number_format($financial['late_due']) }}</div><div class="muted">مستحقات التأخير المعلّقة</div></div>
</div>
<div class="grid2">
<div class="card"><h2>توزيع الكتب حسب الكليات / الأقسام</h2>
@php($max=$distribution->max('copies')?:1)
@foreach($distribution as $r)<div class="drow"><span>{{ $r['name'] }} ({{ $r['dewey'] }})</span><strong>{{ $r['copies'] }} نسخة</strong></div>
<div class="progress"><div style="width:{{ round($r['copies']/$max*100) }}%"></div></div>@endforeach</div>
<div class="card"><h2>الكتب الأكثر استعارة</h2>
@foreach($mostBorrowed as $i=>$t)<div class="drow"><span><span class="badge" style="background:var(--acc500);color:var(--brand950)">{{ $i+1 }}</span> {{ $t->title }}</span>
<strong>{{ $t->loans_count }} مرة</strong></div>@endforeach</div>
</div>
<div class="card"><h2>سجل النسخ — نسخة نسخة ({{ $copies->total() }})</h2>
<div><a class="chip {{ !request('status')?'active':'' }}" href="{{ route('inventory.index') }}">الكل ({{ $total }})</a>
@foreach(\App\Models\Copy::STATUSES as $k=>$v)<a class="chip {{ request('status')===$k?'active':'' }}" href="{{ route('inventory.index',['status'=>$k]) }}">{{ $v }} ({{ $byStatus[$k]??0 }})</a>@endforeach</div>
<div class="tbl-wrap"><table style="min-width:820px"><tr><th>العنوان</th><th>باركود النسخة</th><th>الكلية / القسم</th><th>الرف</th><th>حالة النسخة</th><th>عند من؟ / موعد الإرجاع</th></tr>
@foreach($copies as $c)<tr><td style="white-space:normal">{{ $c->title?->title }}</td><td class="mono" dir="ltr">{{ $c->barcode }}</td>
<td>{{ $c->title?->category?->name_ar }}</td><td>{{ $c->shelf }}</td>
<td><span class="badge {{ ['available'=>'b-green','loaned'=>'b-sky','reserved'=>'b-violet','damaged'=>'b-red','lost'=>'b-slate','processing'=>'b-amber','written_off'=>'b-slate'][$c->status]??'' }}">{{ $c->statusLabel() }}</span></td>
<td>@if($c->activeLoan)@if($canSeeBorrower){{ $c->activeLoan->user?->name }} — @endif{{ $c->activeLoan->due_at?->toDateString() }}@else—@endif</td></tr>@endforeach
</table></div>{{ $copies->links() }}</div>
@endsection
