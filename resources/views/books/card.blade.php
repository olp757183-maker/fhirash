@extends('layouts.app')@section('title','بطاقة كتاب وملصقات النسخ')@section('content')
<div class="card" style="max-width:56rem;margin:auto">
  <div class="row no-print" style="align-items:center;margin-bottom:.75rem">
    <div><h1 style="margin:0">{{ $title->title }}</h1><p class="sub" style="margin:0">{{ $title->author }} — {{ $title->category?->name_ar }}</p></div>
    <div style="flex:0;display:flex;gap:.5rem;white-space:nowrap">
      <button type="button" class="btn" onclick="window.print()">طباعة الملصقات</button>
      <a class="btn ghost" href="{{ route('books.show',$title) }}">رجوع</a>
    </div>
  </div>
  <div class="no-print">
    <div class="drow"><span>الكود</span><strong class="mono" dir="ltr">{{ $title->code }}</strong></div>
    <div class="drow"><span>ISBN</span><strong class="mono" dir="ltr">{{ $title->isbn ?? '—' }}</strong></div>
    <div class="drow"><span>رقم ديوي</span><strong class="mono" dir="ltr">{{ $title->dewey_code ?? $title->category?->dewey ?? '—' }}</strong></div>
    <div class="drow"><span>الرف</span><strong>{{ $title->shelf ?? '—' }}</strong></div>
  </div>

  <h2 class="no-print" style="margin-top:1rem;font-size:1rem">ملصقات باركود النسخ ({{ $title->copies->count() }}) — مقاس {{ $labelCfg['width'] }}×{{ $labelCfg['height'] }} مم</h2>
  @foreach($title->copies->chunk($labelCfg['per_page']) as $pageCopies)
    <div class="bc-page">
      <div class="bc-grid" style="--bc-cols:{{ $labelCfg['per_row'] }};--bc-w:{{ $labelCfg['width'] }}mm;--bc-h:{{ $labelCfg['height'] }}mm">
        @foreach($pageCopies as $c)
          @include('books._label',['title'=>$title,'copy'=>$c])
        @endforeach
      </div>
    </div>
  @endforeach
</div>
@endsection
