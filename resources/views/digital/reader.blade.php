@extends('layouts.app')@section('title','قارئ PDF')@section('content')
<div class="card"><h1>قارئ PDF — {{ $ebook->title }}</h1>
<p class="sub">{{ $ebook->author }}@if($ebook->pages) — {{ $ebook->pages }} صفحة @endif</p>
<div class="info-box" style="min-height:16rem;display:grid;place-items:center;text-align:center">
<div>هذا كتاب عرض تجريبي بلا ملف PDF مرفوع بعد.<br>الكتب المرفوعة فعليًا تُقرأ هنا داخل الموقع مباشرة.</div></div>
<p><a class="btn ghost" href="{{ route('digital.index') }}">رجوع للمكتبة الإلكترونية</a></p></div>
@endsection
