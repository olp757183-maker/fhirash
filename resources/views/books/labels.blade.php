@extends('layouts.app')@section('title','طباعة ملصقات النسخ')@section('content')
@php($allStickers = $titles->flatMap(fn($t) => $t->copies->map(fn($c) => ['title'=>$t,'copy'=>$c])))
<div class="card">
  <div class="row no-print" style="align-items:center;margin-bottom:1rem">
    <div>
      <h1 style="margin:0">ملصقات باركود النسخ ({{ $copiesCount }} ملصقًا)</h1>
      <p class="sub" style="margin:0">عدد العناوين المحددة: {{ $titles->count() }} — مقاس {{ $labelCfg['width'] }}×{{ $labelCfg['height'] }} مم ({{ $labelCfg['per_page'] }} ملصق/صفحة).</p>
    </div>
    <div style="flex:0;display:flex;gap:.5rem;white-space:nowrap">
      <button type="button" class="btn" onclick="window.print()">طباعة الكل</button>
      <a class="btn ghost" href="{{ route('books.index') }}">رجوع</a>
    </div>
  </div>
  @forelse($allStickers->chunk($labelCfg['per_page']) as $pageStickers)
    <div class="bc-page">
      <div class="bc-grid" style="--bc-cols:{{ $labelCfg['per_row'] }};--bc-w:{{ $labelCfg['width'] }}mm;--bc-h:{{ $labelCfg['height'] }}mm">
        @foreach($pageStickers as $item)
          @include('books._label',['title'=>$item['title'],'copy'=>$item['copy']])
        @endforeach
      </div>
    </div>
  @empty
    <p class="muted">لم يُحدَّد أي كتاب يحتوي على نسخ.</p>
  @endforelse
</div>
@endsection
