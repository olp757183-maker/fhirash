@extends('layouts.app')@section('title',$title->title)@section('content')
<div class="card"><div class="row">@if($title->cover_image)<img src="{{ route('books.cover',$title) }}" alt="{{ $title->title }}" class="cover cover-lg" style="object-fit:cover">@else<span class="cover cover-lg">{{ mb_substr($title->title,0,2) }}</span>@endif
<div><h1>{{ $title->title }}</h1><p class="sub" dir="ltr">{{ $title->title_en }}</p>
<span class="badge b-green">{{ $title->statusLabel() }}</span>
@if($title->internal_only)<span class="badge b-amber">داخلي فقط</span>@endif</div></div>
@php($rows=['المؤلف'=>$title->author.($title->author_en?' ('.$title->author_en.')':''),
'المتاح/الإجمالي'=>$title->copies->where('status','available')->count().'/'.$title->copies->count(),
'الكلية / القسم'=>$title->category?->name_ar,'الكود'=>$title->code,'ISBN'=>$title->isbn,'الباركود'=>$title->barcode,
'الرف / كود ديوي'=>($title->shelf??'—').' / '.($title->dewey_code??'—'),
'دار النشر / السنة'=>($title->publisher??'—').' / '.($title->publish_year??'—'),
'مصدر الاقتناء'=>$title->acq_source,'اسم المستلم منه'=>$title->acq_from,
'سعر الشراء / الاستبدال'=>number_format($title->purchase_price??0).' / '.number_format($title->replacement_price??0).' ريال',
'تاريخ الإضافة'=>$title->created_at->toDateString()])
@foreach($rows as $k=>$v)<div class="drow"><span class="muted">{{ $k }}</span><strong>{{ $v??'—' }}</strong></div>@endforeach
@foreach($title->customValues as $cv)<div class="drow"><span class="muted">{{ $cv->field?->label }}</span><strong>{{ $cv->value }}</strong></div>@endforeach
<h2>سجل نسخ هذا العنوان ({{ $title->copies->count() }})</h2>
<div class="tbl-wrap"><table><tr><th>باركود النسخة</th><th>حالة النسخة</th><th>الرف</th><th>عند من؟</th></tr>
@foreach($title->copies as $c)<tr><td class="mono" dir="ltr">{{ $c->barcode }}</td>
<td><span class="badge {{ ['available'=>'b-green','loaned'=>'b-sky','reserved'=>'b-violet','damaged'=>'b-red','lost'=>'b-slate','processing'=>'b-amber','written_off'=>'b-slate'][$c->status]??'' }}">{{ $c->statusLabel() }}</span></td>
<td>{{ $c->shelf }}</td>
<td>@if($c->activeLoan)@if($canSeeBorrower)معارة إلى {{ $c->activeLoan->user?->name }} — @else معارة — @endif الإرجاع {{ $c->activeLoan->due_at?->toDateString() }}@else—@endif</td></tr>@endforeach
</table></div>
</div>@endsection
