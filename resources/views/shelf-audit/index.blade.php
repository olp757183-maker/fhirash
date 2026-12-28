@extends('layouts.app')@section('title','جرد الرفوف بالمسح')@section('content')
<h1>جرد الرفوف بالمسح</h1>
<p class="sub">الجرد على مستوى النسخة لا العنوان، بما فيها النسخ المعارة، فغيابها موثّق ولا يُحسب فقدانًا.</p>
@if(!$running)
@if($staff)<div class="card"><h2>إعداد جلسة جرد جديدة</h2>
<form method="post" action="{{ route('shelf_audit.store') }}">@csrf<div class="grid3">
<div><label>الكلية / القسم (اختياري)</label><select name="category_id"><option value="">كل الكليات / الأقسام</option>
@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name_ar }}</option>@endforeach</select></div>
<div><label>الرف *</label><select name="shelf" required><option value="كل الرفوف">كل الرفوف</option>
@foreach($shelves as $s)<option>{{ $s }}</option>@endforeach</select></div>
<div><button class="btn">بدء الجرد</button></div></div></form>
<p class="muted">جرّب: الكلية / القسم «اللغات» والرف «D-3» — المتوقع 8 نسخ… امسح BC1009-01 ثم BC1009-02… وجرّب مسح BC1009 (باركود العنوان).</p></div>
@else<div class="card">لا جلسة جرد جارية. إعداد الجلسات لأمين المكتبة ومدير النظام.</div>@endif
@else
<div class="card" style="border-color:var(--brand200)"><div class="row">
<div><h2>جلسة جارية — {{ $running->category_name ?? 'كل الكليات / الأقسام' }} / رف {{ $running->shelf }}</h2>
<p class="sub">بدأت {{ $running->created_at->format('Y-m-d H:i') }} — المتوقع {{ count($classified['expected']) }} نسخة</p></div>
@if($staff)<div style="flex:0"><form method="post" action="{{ route('shelf_audit.finish',$running) }}"
onsubmit="return confirm('إنهاء الجرد؟ المتاحة غير الممسوحة ستُحسب مفقودة فعلًا.')">@csrf
<button class="btn acc">إنهاء الجرد</button></form></div>@endif</div>
@php($pct=count($classified['expected'])?round(count($classified['found'])/count($classified['expected'])*100):0)
<p>وُجدت {{ count($classified['found']) }} من أصل {{ count($classified['expected']) }} نسخة متوقعة — {{ $pct }}%</p>
<div class="progress"><div style="width:{{ $pct }}%;background:#10b981"></div></div>
@if($staff)<form method="post" action="{{ route('shelf_audit.scan',$running) }}" class="row" style="margin-top:1rem">@csrf
<div><input name="barcode" id="shelfBarcodeInput" dir="ltr" autofocus placeholder="امسح أو اكتب باركود النسخة (مثل BC1009-01)…" data-barcode-input data-barcode-next="shelfScanSubmit"></div>
<div style="flex:0"><button type="button" class="btn secondary" onclick="openCameraScanner('shelfBarcodeInput','shelfScanSubmit',{autoSubmit:true})" title="مسح بالكاميرا" aria-label="مسح بالكاميرا">📷 مسح بالكاميرا</button> <button type="submit" id="shelfScanSubmit" class="btn">مسح</button></div></form>@endif
<div class="grid2" style="margin-top:1rem">
@foreach([['found','وُجدت على الرف','b-green'],['missing','متاحة بانتظار المسح — تُحسب مفقودة فعلًا عند الإنهاء','b-red'],
['loaned','معارة موثّقة — لا تُحسب مفقودة','b-sky'],['other','موثّقة بحالة أخرى','b-amber']] as [$key,$label,$cls])
<div class="card"><h3><span class="badge {{ $cls }}">{{ $label }}</span> ({{ count($classified[$key]) }})</h3>
@foreach($classified[$key] as $c)<div class="drow"><span>{{ $c->title?->title }}</span>
<span class="mono" dir="ltr">{{ $c->barcode }}</span></div>
@if($key==='loaned'&&$c->activeLoan)<p class="muted">{{ $c->activeLoan->user?->name }} — الإرجاع {{ $c->activeLoan->due_at?->toDateString() }}</p>@endif
@if($key==='other')<p class="muted">{{ $c->statusLabel() }}</p>@endif
@endforeach</div>@endforeach
</div></div>
@endif
<div class="card"><h2>جلسات الجرد</h2>
@forelse($sessions as $s)<div class="drow"><span>{{ $s->category_name ?? 'كل الكليات / الأقسام' }} — رف {{ $s->shelf }} · {{ $s->created_at->format('Y-m-d H:i') }}</span>
<span class="badge {{ $s->status==='running'?'b-amber':'b-green' }}">{{ $s->status==='running'?'جارٍ':'منتهٍ' }}</span></div>
@if($s->summary)<p class="muted">المتوقع {{ $s->summary['expected'] }} = وُجدت {{ $s->summary['found'] }} + معارة موثّقة {{ $s->summary['loaned'] }}
+ موثّقة بحالة أخرى {{ $s->summary['other'] }} + مفقودة فعلًا {{ $s->summary['missing'] }}.
@if($s->summary['missing_barcodes'])المفقودة: <span class="mono" dir="ltr">{{ implode('، ',$s->summary['missing_barcodes']) }}</span>@endif</p>@endif
@empty<p class="muted">لا جلسات جرد بعد.</p>@endforelse</div>
@endsection
